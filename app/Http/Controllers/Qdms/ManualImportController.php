<?php
namespace App\Http\Controllers\Qdms;

use App\Http\Controllers\Controller;
use App\Models\Qdms\System;
use App\Support\QdmsAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Import is suggestions-only: never modifies an existing source or publishes an unreviewed document. */
class ManualImportController extends Controller
{
    public function import(Request $request,System $system)
    {
        QdmsAccess::check($system,'edit');
        $request->validate(['file'=>'required|file|max:5120']);
        $file=$request->file('file');
        $extension=strtolower((string)$file->getClientOriginalExtension());
        if(!in_array($extension,['txt','csv','docx','xlsx','pdf'],true))
            throw ValidationException::withMessages(['file'=>'TXT, CSV, DOCX, XLSX veya PDF seçin.']);
        $path=$file->getRealPath();$text='';
        if(in_array($extension,['txt','csv'],true)) {
            $text=(string)file_get_contents($path);
        } elseif(in_array($extension,['docx','xlsx'],true)) {
            if(!class_exists(\ZipArchive::class) || !class_exists(\DOMDocument::class))
                throw ValidationException::withMessages(['file'=>'Word/Excel içe aktarma için PHP zip ve dom uzantıları etkin olmalı.']);
            $zip=new \ZipArchive();
            if($zip->open($path)!==true)throw ValidationException::withMessages(['file'=>'Dosya okunamadı.']);
            try {
                $target=$extension==='docx'?'word/document.xml':'xl/worksheets/sheet1.xml';
                $index=$zip->locateName($target);
                if($index===false || $zip->statIndex($index)['size']>800000)
                    throw ValidationException::withMessages(['file'=>'Dosya içeriği çok büyük veya geçersiz.']);
                $xml=$zip->getFromIndex($index);
                $doc=new \DOMDocument();
                if(!@$doc->loadXML($xml,LIBXML_NONET))throw ValidationException::withMessages(['file'=>'XML içeriği çözümlenemedi.']);
                $xp=new \DOMXPath($doc);
                if($extension==='docx') {
                    $xp->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                    foreach($xp->query('//w:body/w:p | //w:tbl/w:tr/w:tc/w:p') as $p){
                        $line='';foreach($xp->query('.//w:t',$p) as $node)$line.=$node->textContent;
                        if(trim($line)!=='')$text.=$line."\n";
                    }
                } else {
                    $xp->registerNamespace('x','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                    $shared=[];$si=$zip->getFromName('xl/sharedStrings.xml');
                    if($si && strlen($si)<800000){$strings=new \DOMDocument();if(@$strings->loadXML($si,LIBXML_NONET)){
                        $sx=new \DOMXPath($strings);$sx->registerNamespace('x','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                        foreach($sx->query('//x:si') as $node)$shared[]=trim($node->textContent);
                    }}
                    foreach($xp->query('//x:sheetData/x:row') as $row){
                        $cells=[];
                        foreach($xp->query('./x:c',$row) as $cell){
                            $v=$xp->query('./x:v | ./x:is/x:t',$cell)->item(0);
                            $val=$v?$v->textContent:'';
                            if($cell->getAttribute('t')==='s')$val=$shared[(int)$val]??'';
                            $cells[]=$val;
                        }
                        if($cells)$text.=implode(' | ',$cells)."\n";
                    }
                }
            } finally { $zip->close(); }
        } else {
            if(!class_exists(\Smalot\PdfParser\Parser::class))
                throw ValidationException::withMessages(['file'=>'PDF içe aktarma eklentisi kurulu değil. PDF metnini kopyalayıp madde alanına yapıştırabilir veya önce DOCX kullanabilirsiniz.']);
            try{$parser=new \Smalot\PdfParser\Parser();$text=$parser->parseFile($path)->getText();}
            catch(\Throwable $e){throw ValidationException::withMessages(['file'=>'PDF metni okunamadı. Taranmış PDF için OCR gerekir.']);}
        }
        $text=trim(mbOrSubstr($text,100000));
        if($text==='')throw ValidationException::withMessages(['file'=>'Aktarılacak metin bulunamadı. Görsel tarama dosyaları OCR gerektirir.']);
        $outline=[];$extra='';
        foreach(preg_split('/\r\n|\r|\n/u',$text)?:[] as $line){
            $line=trim($line);
            if($line==='')continue;
            if(preg_match('/^(\d+(?:\.\d+){0,5})\.?\s+(.+)$/u',$line,$matches)){
                $outline[]=['code'=>$matches[1],'title'=>trim($matches[2]),'body'=>'','source_id'=>null];
            } elseif($outline) {
                $idx=count($outline)-1;
                if(strlen($outline[$idx]['body'])+strlen($line)<6000)$outline[$idx]['body'].=($outline[$idx]['body']!==''?"\n":'').$line;
            } else $extra.=$line."\n";
            if(count($outline)>=100)break;
        }
        if(!$outline) $outline[]=['code'=>'1','title'=>'İçe aktarılan içerik','body'=>mbOrSubstr($text,5900),'source_id'=>null];
        return response()->json(['outline'=>$outline,'intro'=>trim(mbOrSubstr($extra,4000)),
            'warning'=>'Bu otomatik ön ayrıştırmadır. Madde numaralarını ve başlıkları doğrulamadan yayın sürecine göndermeyin.'])
            ->header('Cache-Control','private, no-store');
    }
}
function mbOrSubstr(string $text,int $length): string { return function_exists('mb_substr')?mb_substr($text,0,$length,'UTF-8'):substr($text,0,$length); }
