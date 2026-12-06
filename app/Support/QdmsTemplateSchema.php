<?php

namespace App\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** JSON-based, versioned QDMS template layout. No raw HTML is stored. */
final class QdmsTemplateSchema
{
    private const TYPES = ['heading', 'paragraph', 'bullet_list', 'ordered_list', 'table', 'field', 'image', 'flowchart', 'divider', 'page_break', 'revision_history'];
    private const FIELD_TYPES = ['text', 'textarea', 'number', 'date', 'select', 'checkbox'];

    public static function starter(): array
    {
        $make = static fn (string $type, array $props) => array_merge(['id' => (string) Str::uuid(), 'type' => $type], $props);
        return [
            'header' => ['logo'=>true, 'title'=>true, 'document_no'=>true, 'revision'=>true, 'publish_date'=>true],
            'footer' => ['page_number'=>true, 'approvals'=>true],
            'page' => ['size'=>'A4', 'orientation'=>'portrait'],
            'blocks' => [
                $make('heading', ['level'=>1, 'text'=>'AMAÇ']),
                $make('paragraph', ['text'=>'']),
                $make('heading', ['level'=>1, 'text'=>'KAPSAM']),
                $make('paragraph', ['text'=>'']),
                $make('heading', ['level'=>1, 'text'=>'SORUMLULUKLAR']),
                $make('paragraph', ['text'=>'']),
                $make('heading', ['level'=>1, 'text'=>'UYGULAMA']),
                $make('heading', ['level'=>2, 'text'=>'İşlem Adımları']),
                $make('bullet_list', ['items'=>[['text'=>'Kontrol adımı', 'level'=>0]]]),
            ],
        ];
    }

    public static function fromVersion($version): array
    {
        $schema = $version?->body_schema ?? [];
        if (($schema['format'] ?? '') === 'blocks_v1') {
            return [
                'header'=>$version->header_schema ?? [],
                'footer'=>$version->footer_schema ?? [],
                'page'=>$version->page_schema ?? [],
                'blocks'=>$schema['blocks'] ?? [],
            ];
        }
        // Compatible with V1.1 plain-text drafts; convert only in the editor view.
        $blocks = [];
        foreach (preg_split('/\r\n|\r|\n/u', (string)($schema['text'] ?? '')) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            if (preg_match('/^(\d+(?:\.\d+)*)(?:\.)?\s+(.+)$/u', $line, $m)) {
                $blocks[] = ['id'=>(string) Str::uuid(), 'type'=>'heading', 'level'=>min(4, count(explode('.', $m[1]))), 'text'=>$m[2]];
            } elseif (preg_match('/^[*\-•]\s*(.+)$/u', $line, $m)) {
                $blocks[] = ['id'=>(string) Str::uuid(), 'type'=>'bullet_list', 'items'=>[['text'=>$m[1], 'level'=>0]]];
            } else {
                $blocks[] = ['id'=>(string) Str::uuid(), 'type'=>'paragraph', 'text'=>$line];
            }
        }
        $defaults = self::starter();
        return ['header'=>$version?->header_schema ?? $defaults['header'], 'footer'=>$version?->footer_schema ?? $defaults['footer'], 'page'=>$version?->page_schema ?? $defaults['page'], 'blocks'=>$blocks ?: $defaults['blocks']];
    }

    public static function parse(string $json): array
    {
        $input = json_decode($json, true);
        if (!is_array($input) || !is_array($input['blocks'] ?? null)) self::invalid('Şablon verisi geçersiz.');
        if (count($input['blocks']) > 250) self::invalid('En fazla 250 blok eklenebilir.');
        $d = self::starter();
        $header = [];
        foreach (array_keys($d['header']) as $k) $header[$k] = (bool)($input['header'][$k] ?? false);
        $footer = [];
        foreach (array_keys($d['footer']) as $k) $footer[$k] = (bool)($input['footer'][$k] ?? false);
        $page = ['size'=>in_array($input['page']['size'] ?? null, ['A4','A3'],true) ? $input['page']['size'] : 'A4',
                 'orientation'=>in_array($input['page']['orientation'] ?? null, ['portrait','landscape'],true) ? $input['page']['orientation'] : 'portrait'];
        $page += self::formPage(is_array($input['page']??null)?$input['page']:[]);
        $blocks = []; $ids = []; $keys = [];
        foreach ($input['blocks'] as $i=>$raw) {
            if (!is_array($raw) || !in_array($raw['type'] ?? null, self::TYPES,true)) self::invalid('Geçersiz blok türü: '.($i+1));
            $id = (string)($raw['id'] ?? '');
            if (!Str::isUuid($id) || isset($ids[$id])) self::invalid('Tekrarlanan veya geçersiz blok kimliği.');
            $ids[$id] = true;
            $type = $raw['type'];
            $b = ['id'=>$id,'type'=>$type];
            switch ($type) {
                case 'heading':
                    $b['level'] = max(1,min(4,(int)($raw['level'] ?? 1)));
                    $b['text'] = self::text($raw['text'] ?? '', 350);
                    $b['style'] = QdmsTypography::normalize($raw['style'] ?? null);
                    $number = trim((string)($raw['number_override'] ?? ''));
                    if ($number !== '' && preg_match('/^\d+(?:\.\d+){0,5}$/', $number)) $b['number_override'] = $number;
                    break;
                case 'paragraph':
                    $b['text'] = self::text($raw['text'] ?? '', 12000);
                    $b['style'] = QdmsTypography::normalize($raw['style'] ?? null);
                    // Optional V3.3.1 inline source mapping; original text remains authoritative.
                    if (array_key_exists('inline_data', $raw)) {
                        $inline = $raw['inline_data'];
                        if (!is_array($inline)) self::invalid('Metin içi veri eşleştirmesi geçersiz.');
                        $source=self::text($inline['source_key']??'',100);
                        if ($source!=='' && !preg_match('/^(join|register|table|qdms|context):[A-Za-z0-9_]+$/D',$source)) self::invalid('Metin içi veri kaynağı geçersiz.');
                        $items=$inline['items']??[];
                        if (!is_array($items)||!array_is_list($items)||count($items)>8) self::invalid('Bir paragrafta en fazla 8 veri alanı olabilir.');
                        $clean=[];$tokens=[];
                        foreach ($items as $item) {
                            if (!is_array($item)) self::invalid('Metin içi alan geçersiz.');
                            $token=self::text($item['token']??'',24);
                            $field=self::text($item['field']??'',100);
                            if (!preg_match('/^\[\[VERI[1-9][0-9]*\]\]$/D',$token) || isset($tokens[$token])) self::invalid('Metin içi alan işareti geçersiz.');
                            if ($field!=='' && preg_match('/[\x00-\x1F\x7F]/',$field)) self::invalid('Metin içi sütun adı geçersiz.');
                            $tokens[$token]=true;
                            $clean[]=['token'=>$token,'field'=>$field];
                        }
                        $b['inline_data']=['source_key'=>$source,
                          'filter_field'=>self::text($inline['filter_field']??'',100),
                          'filter_value'=>self::text($inline['filter_value']??'',120),
                          'items'=>$clean];
                    }
                    if (isset($b['inline_data']) && in_array($raw['inline_data']['record_mode']??null,['active','manual'],true)) $b['inline_data']['record_mode']=$raw['inline_data']['record_mode'];
                    break;
                case 'bullet_list': case 'ordered_list':
                    $items = $raw['items'] ?? [];
                    if (!is_array($items) || count($items)>100) self::invalid('Liste en fazla 100 satır olabilir.');
                    $b['items'] = [];
                    foreach ($items as $item) {
                        if (!is_array($item)) self::invalid('Liste satırı geçersiz.');
                        $b['items'][] = ['text'=>self::text($item['text'] ?? '',500), 'level'=>max(0,min(3,(int)($item['level'] ?? 0)))];
                    }
                    break;
                case 'table':
                    $columns = $raw['columns'] ?? []; $rows=$raw['rows'] ?? [];
                    if (!is_array($columns) || !is_array($rows) || count($rows)>80 || count($columns)<1) self::invalid('Tabloda en az bir sütun ve en fazla 80 satır olmalıdır.');
                    $b['columns'] = array_map(fn($c)=>self::text($c,150),$columns);
                    $b['rows'] = [];
                    foreach ($rows as $r) {
                        if (!is_array($r)) self::invalid('Tablo satırı geçersiz.');
                        $b['rows'][] = array_map(fn($c)=>self::text($c,500),array_slice(array_pad($r,count($columns),''),0,count($columns)));
                    }
                    // Optional V3.2 design metadata. Legacy table columns/rows are unchanged.
                    if (array_key_exists('table_design', $raw)) {
                        $design=$raw['table_design'];
                        if (!is_array($design)) self::invalid('Tablo tasarımı geçersiz.');
                        $ncol=count($b['columns']); $nrow=count($b['rows']);
                        $meta=['cells'=>[], 'merges'=>[], 'widths'=>[], 'heights'=>[],
                            'repeat_header'=>(bool)($design['repeat_header']??false),
                            'avoid_row_break'=>(bool)($design['avoid_row_break']??true)];
                        $widths=$design['widths']??[]; $heights=$design['heights']??[];
                        if (!is_array($widths) || !is_array($heights) || count($heights)>80) self::invalid('Tablo ölçüleri geçersiz.');
                        for ($c=0;$c<$ncol;$c++) $meta['widths'][]=max(40,min(600,(int)($widths[$c]??120)));
                        for ($r=0;$r<$nrow;$r++) $meta['heights'][]=max(24,min(180,(int)($heights[$r]??30)));
                        $styles=$design['cells']??[];
                        if (!is_array($styles) || count($styles)>1000) self::invalid('Çok fazla hücre biçimi var.');
                        foreach ($styles as $key=>$style) {
                            if (!preg_match('/^(-1|[0-9]{1,2}):([0-9]+)$/D',(string)$key,$m) || !is_array($style)) self::invalid('Hücre biçimi geçersiz.');
                            $r=(int)$m[1];$c=(int)$m[2];
                            if ($r>= $nrow || $c>= $ncol) self::invalid('Hücre biçimi sınır dışı.');
                            $cell=[];
                            foreach (['bold','italic','underline','border'] as $prop) if (array_key_exists($prop,$style)) $cell[$prop]=(bool)$style[$prop];
                            foreach (['color','background','border_color'] as $prop) {
                                if (array_key_exists($prop,$style)) {
                                    if (!is_string($style[$prop]) || !preg_match('/^#[0-9a-fA-F]{6}$/D',$style[$prop])) self::invalid('Hücre rengi geçersiz.');
                                    $cell[$prop]=$style[$prop];
                                }
                            }
                            foreach (['align'=>['left','center','right'],'valign'=>['top','middle','bottom']] as $prop=>$allowed) {
                                if (array_key_exists($prop,$style)) {
                                    if (!in_array($style[$prop],$allowed,true)) self::invalid('Hücre hizalaması geçersiz.');
                                    $cell[$prop]=$style[$prop];
                                }
                            }
                            if (array_key_exists('font_size',$style)) $cell['font_size']=max(8,min(20,(int)$style['font_size']));
                            $meta['cells'][$key]=$cell;
                        }
                        $merges=$design['merges']??[];
                        if (!is_array($merges) || !array_is_list($merges) || count($merges)>100) self::invalid('Hücre birleştirmeleri geçersiz.');
                        $covered=[];
                        foreach ($merges as $merge) {
                            if (!is_array($merge)) self::invalid('Birleştirme verisi geçersiz.');
                            $r=(int)($merge['row']??-1);$c=(int)($merge['col']??-1);
                            $rs=(int)($merge['rowspan']??0);$cs=(int)($merge['colspan']??0);
                            if ($r<0 || $c<0 || $rs<1 || $cs<1 || ($rs===1&&$cs===1) || $r+$rs>$nrow || $c+$cs>$ncol) self::invalid('Birleştirilen hücreler tablo sınırını aşıyor.');
                            for ($rr=$r;$rr<$r+$rs;$rr++) for ($cc=$c;$cc<$c+$cs;$cc++) {
                                $k=$rr.':'.$cc;if (isset($covered[$k])) self::invalid('Hücre birleştirmeleri çakışıyor.');$covered[$k]=true;
                            }
                            $meta['merges'][]=['row'=>$r,'col'=>$c,'rowspan'=>$rs,'colspan'=>$cs];
                        }
                        $dyn=$design['dynamic_rows']??[];
                        if (!is_array($dyn)) self::invalid('Dinamik satır tanımı geçersiz.');
                        $mapping=$dyn['mapping']??[];
                        if (!is_array($mapping) || count($mapping)>$ncol) self::invalid('Dinamik sütun eşleştirmesi geçersiz.');
                        $cleanMapping=[];
                        foreach ($mapping as $index=>$field) {
                            if (!ctype_digit((string)$index) || (int)$index >= $ncol) self::invalid('Dinamik sütun numarası geçersiz.');
                            $cleanMapping[(string)$index]=self::text($field,100);
                        }
                        $source=self::text($dyn['source_key']??'',100);
                        if ($source!=='' && !preg_match('/^(join|register|table|qdms|context):[A-Za-z0-9_]+$/D',$source)) self::invalid('Dinamik veri kaynağı anahtarı geçersiz.');
                        $filter=self::text($dyn['filter_field']??'id',100);
                        if ($filter!=='' && preg_match('/[\x00-\x1F\x7F]/',$filter)) self::invalid('Kayıt filtre alanı geçersiz.');
                        $meta['dynamic_rows']=[
                            'enabled'=>(bool)($dyn['enabled']??false),
                            'source_key'=>$source,'filter_field'=>$filter,
                            'filter_value'=>self::text($dyn['filter_value']??'',120),
                            'mapping'=>$cleanMapping,
                            'template_row'=>$nrow?max(0,min($nrow-1,(int)($dyn['template_row']??0))):0,
                        ];
                        if (in_array($dyn['record_mode']??null,['active','manual','all'],true)) $meta['dynamic_rows']['record_mode']=$dyn['record_mode'];
                        if (isset($dyn['presentation'])) {
                            $p=$dyn['presentation'];
                            if(!is_array($p)||!in_array($p['layout']??'rows',['rows','vertical','horizontal','cards'],true)||!in_array($p['empty']??'table',['table','hide','message'],true)||!in_array($p['direction']??'asc',['asc','desc'],true))self::invalid('İlişkili kayıt sunumu geçersiz.');
                            $sort=self::text($p['sort']??'',100);
                            if($sort!==''&&!in_array($sort,$cleanMapping,true))self::invalid('Sıralama sütunu seçili alanlarda bulunamadı.');
                            $limit=(int)($p['limit']??0);if($limit<0||$limit>200)self::invalid('Kayıt sınırı 0-200 olmalıdır.');
                            $meta['dynamic_rows']['presentation']=['layout'=>$p['layout']??'rows','empty'=>$p['empty']??'table','direction'=>$p['direction']??'asc','sort'=>$sort,'limit'=>$limit];
                        }
                        if (array_key_exists('cell_bindings',$design)) {
                            $cellBindings=$design['cell_bindings'];
                            if (!is_array($cellBindings) || count($cellBindings)>200) self::invalid('Hücre veri bağlantıları geçersiz.');
                            if ($cellBindings && $meta['dynamic_rows']['enabled']) self::invalid('Tekil hücre bağlantısı ve tekrarlanan satır ayrı tablolarda kullanılmalıdır.');
                            $meta['cell_bindings']=[];
                            foreach($cellBindings as $pos=>$cb){
                                if(!is_array($cb)||!preg_match('/^([0-9]{1,2}):([0-9]+)$/D',(string)$pos,$m)||(int)$m[1]>=$nrow||(int)$m[2]>=$ncol) self::invalid('Hücre bağlantısı tablo sınırı dışında.');
                                $src=self::text($cb['source_key']??'',100);$field=self::text($cb['field']??'',100);$filter=self::text($cb['filter_field']??'',100);
                                $mode=$cb['record_mode']??'';$value=self::text($cb['filter_value']??'',120);
                                if(!preg_match('/^(join|register|table|qdms|context):[A-Za-z0-9_]+$/D',$src)||$field===''||$filter===''||!in_array($mode,['active','manual'],true)||($mode==='manual'&&$value==='')) self::invalid('Tekil hücre bağlantısı eksik.');
                                foreach($meta['merges'] as $merge){$r=(int)$m[1];$c=(int)$m[2];if($r>=$merge['row']&&$r<$merge['row']+$merge['rowspan']&&$c>=$merge['col']&&$c<$merge['col']+$merge['colspan']&&($r!==$merge['row']||$c!==$merge['col']))self::invalid('Birleştirilmiş hücrenin gizli alanına veri bağlanamaz.');}
                                $meta['cell_bindings'][$pos]=['source_key'=>$src,'field'=>$field,'filter_field'=>$filter,'filter_value'=>$value,'record_mode'=>$mode];
                                if(array_key_exists('prefix',$cb)) $meta['cell_bindings'][$pos]['prefix']=self::text($cb['prefix'],500);
                            }
                        }
                        $b['table_design']=$meta;
                    }
                    break;
                case 'revision_history':
                    // Read-only per-document publication history; never a global list.
                    $b['title'] = self::text($raw['title'] ?? 'REVİZYON GEÇMİŞİ', 150);
                    $labels = is_array($raw['columns'] ?? null) ? $raw['columns'] : [];
                    $b['columns'] = [
                        self::text($labels[0] ?? 'Revizyon', 80),
                        self::text($labels[1] ?? 'Yayın Tarihi', 80),
                        self::text($labels[2] ?? 'Değişiklik Açıklaması', 80),
                    ];
                    $b['width_percent'] = max(40, min(100, (int)($raw['width_percent'] ?? 100)));
                    break;
                case 'field':
                    $key=(string)($raw['key'] ?? '');
                    if (!preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) || isset($keys[$key])) self::invalid('Alan anahtarı benzersiz olmalı: küçük harf, rakam, _.');
                    $keys[$key] = true;
                    $ft = in_array($raw['field_type'] ?? null,self::FIELD_TYPES,true) ? $raw['field_type'] : 'text';
                    $b += ['key'=>$key,'label'=>self::text($raw['label'] ?? '',180), 'field_type'=>$ft,
                           'required'=>(bool)($raw['required'] ?? false), 'options'=>[]];
                    if ($ft === 'select') {
                        $options=$raw['options'] ?? [];
                        if (!is_array($options) || count($options)>60) self::invalid('Seçim listesi en fazla 60 seçenek içerebilir.');
                        $b['options']=array_values(array_unique(array_map(fn($o)=>self::text($o,100), $options)));
                    }
                    // V3.3 optional single-field binding. No existing field data is changed.
                    if (array_key_exists('source_binding',$raw)) {
                        $binding=$raw['source_binding'];
                        if (!is_array($binding)) self::invalid('Dinamik alan kaynağı geçersiz.');
                        $source=self::text($binding['source_key']??'',100);
                        $field=self::text($binding['field']??'',100);
                        $filter=self::text($binding['filter_field']??'',100);
                        if ($source!=='' && !preg_match('/^(join|register|table|qdms|context):[A-Za-z0-9_]+$/D',$source)) self::invalid('Dinamik alan kaynak anahtarı geçersiz.');
                        foreach ([$field,$filter] as $name) if ($name!=='' && preg_match('/[\x00-\x1F\x7F]/',$name)) self::invalid('Veri alanı adı geçersiz.');
                        $b['source_binding']=['source_key'=>$source,'field'=>$field,
                            'filter_field'=>$filter,'filter_value'=>self::text($binding['filter_value']??'',120)];
                    }
                    if (isset($b['source_binding']) && in_array($raw['source_binding']['record_mode']??null,['active','manual'],true)) $b['source_binding']['record_mode']=$raw['source_binding']['record_mode'];
                    break;
                case 'flowchart':
                    $nodes = $raw['nodes'] ?? [];
                    $edges = $raw['edges'] ?? [];
                    if (!is_array($nodes) || !array_is_list($nodes) || count($nodes)>30
                        || !is_array($edges) || !array_is_list($edges) || count($edges)>60) {
                        self::invalid('İş akışı en fazla 30 şekil ve 60 bağlantı içerebilir.');
                    }
                    $b['title'] = self::text($raw['title'] ?? '', 150);
                    $b['width_percent'] = max(40,min(100,(int)($raw['width_percent'] ?? 100)));
                    $b['nodes'] = []; $b['edges'] = []; $nodeIds = [];
                    foreach ($nodes as $node) {
                        if (!is_array($node)) self::invalid('İş akışı şekli geçersiz.');
                        $nodeId = (string)($node['id'] ?? '');
                        if (!preg_match('/^n[1-9][0-9]{0,5}$/D', $nodeId) || isset($nodeIds[$nodeId])) self::invalid('İş akışında şekil kimliği geçersiz.');
                        $shape = (string)($node['shape'] ?? '');
                        if (!in_array($shape,['start','end','process','decision'],true)) self::invalid('İş akışında şekil türü geçersiz.');
                        $nodeIds[$nodeId] = true;
                        $b['nodes'][] = [
                            'id'=>$nodeId,'shape'=>$shape,
                            'x'=>max(95,min(505,(int)($node['x'] ?? 300))),
                            'y'=>max(34,min(366,(int)($node['y'] ?? 200))),
                            'label'=>self::text($node['label'] ?? '',120),
                        ];
                    }
                    foreach ($edges as $edge) {
                        if (!is_array($edge)) self::invalid('İş akışı bağlantısı geçersiz.');
                        $from=(string)($edge['from'] ?? ''); $to=(string)($edge['to'] ?? '');
                        if (!isset($nodeIds[$from], $nodeIds[$to]) || $from===$to) self::invalid('İş akışı bağlantısında kaynak veya hedef geçersiz.');
                        $b['edges'][] = ['from'=>$from,'to'=>$to,'label'=>self::text($edge['label'] ?? '',80)];
                    }
                    break;
                case 'image':
                    $src = self::text($raw['src'] ?? '', 320000);
                    if ($src !== '' && !preg_match('/^(data:image\/[a-zA-Z0-9.+-]+;base64,[A-Za-z0-9+\/=\r\n]+|https?:\/\/.+|\/.+)$/', $src)) self::invalid('Görsel kaynağı geçersiz.');
                    $align = in_array($raw['align'] ?? null, ['left','center','right'], true) ? $raw['align'] : 'center';
                    $fit = in_array($raw['fit'] ?? null, ['contain','cover','fill'], true) ? $raw['fit'] : 'contain';
                    $b += [
                        'src' => $src,
                        'alt' => self::text($raw['alt'] ?? '', 180),
                        'caption' => self::text($raw['caption'] ?? '', 350),
                        'align' => $align,
                        'fit' => $fit,
                        'width_percent' => max(15, min(100, (int)($raw['width_percent'] ?? 70))),
                        'natural_width' => max(0, (int)($raw['natural_width'] ?? 0)),
                        'natural_height' => max(0, (int)($raw['natural_height'] ?? 0)),
                    ];
                    break;
            }
            $blocks[] = $b;
        }
        return ['header'=>$header, 'footer'=>$footer, 'page'=>$page, 'blocks'=>$blocks];
    }

    // Stored in existing page JSON; no database migration.
    public static function formPage(array $page): array
    {
        $raw=$page['form_context']??null;
        if ($raw===null || $raw===[]) return [];
        if (!is_array($raw)) self::invalid('Form kaynagi gecersiz.');
        $source=self::text($raw['source']??'',100);
        $key=self::text($raw['key']??'',100);
        $label=self::text($raw['label']??$key,100);
        $module=self::text($raw['module']??'',100);
        $label2=self::text($raw['label2']??'',100);
        if ($source==='' && $key==='' && $module==='') return [];
        if (!preg_match('/^(?:(?:join|register|table|qdms|context):[A-Za-z0-9_]+|documents|members)$/D',$source)||$key===''||$label==='') self::invalid('Ana kaynak, kimlik ve gorunen alan gereklidir.');
        if (preg_match('/[\x00-\x1F\x7F]/',$key.$label.$label2.$module)) self::invalid('Form alani gecersiz.');
        return ['form_context'=>compact('source','key','label','module')+($label2!==''?['label2'=>$label2]:[])];
    }

    public static function fields(array $schema): array
    {
        return ['fields'=>array_values(array_map(static fn($b)=>array_intersect_key($b,array_flip(['id','key','label','field_type','required','options'])),
            array_filter($schema['blocks']??[], static fn($b)=>($b['type']??null)==='field')))];
    }

    public static function contentFromSubmission(array $blocks, array $values, bool $isFormDefinition = false): array
    {
        $answers=[];
        foreach ($blocks as $b) {
            $id=$b['id']; $type=$b['type'];
            $value=$values[$id] ?? null;
            if (in_array($type,['paragraph','bullet_list','ordered_list','table'],true)) {
                $answers[$id]=self::text($value ?? ($type==='paragraph' && !empty($b['inline_data']['record_mode']) ? ($b['text']??'') : ''),120000);
                if($type==='paragraph'&&!empty($b['inline_data']['source_key'])&&in_array($b['inline_data']['record_mode']??null,['active','manual'],true)){
                    foreach($b['inline_data']['items']??[] as $item)if(!str_contains($answers[$id],$item['token']))self::invalid('Metin icindeki veri isareti silinmis. Baglantiyi kaldirin veya isareti geri ekleyin: '.$item['token'],'content_json');
                }
            } elseif ($type === 'field') {
                $ft=$b['field_type'];
                if ($ft==='checkbox') {
                    $answers[$id]=in_array($value, [true,1,'1','true','on'],true);
                    if (!$isFormDefinition && $b['required'] && !$answers[$id]) self::invalid('Zorunlu onay kutusu: '.$b['label'],'content_json');
                }
                else {
                    $answer=self::text($value ?? '',12000);
                    if (!$isFormDefinition && $b['required'] && trim($answer)==='') self::invalid('Zorunlu alan: '.$b['label'],'content_json');
                    if ($ft==='number' && $answer!=='' && !is_numeric($answer)) self::invalid('Sayı bekleniyor: '.$b['label'],'content_json');
                    if ($ft==='date' && $answer!=='' && !preg_match('/^\d{4}-\d{2}-\d{2}$/',$answer)) self::invalid('Tarih geçersiz: '.$b['label'],'content_json');
                    if ($ft==='select' && $answer!=='' && !in_array($answer,$b['options'],true)) self::invalid('Seçim geçersiz: '.$b['label'],'content_json');
                    $answers[$id]=$answer;
                }
            }
        }
        return ['format'=>'blocks_v1','blocks'=>$blocks,'values'=>$answers];
    }

    public static function defaultAnswer(array $block): string
    {
        switch ($block['type']) {
            case 'paragraph': return $block['text']??'';
            case 'bullet_list': case 'ordered_list':
                return implode("\n",array_map(fn($v)=>str_repeat('  ',(int)($v['level']??0)).($v['text']??''),$block['items']??[]));
            case 'table': return implode("\n",array_map(fn($r)=>implode(' | ', $r),$block['rows']??[]));
        }
        return '';
    }

    private static function text($value,int $max): string
    {
        if (!is_scalar($value) && $value!==null) self::invalid('Metin alanı geçersiz.');
        $str=(string)$value;
        if ((function_exists('mb_strlen') ? mb_strlen($str, 'UTF-8') : strlen($str)) > $max) self::invalid('Bir metin alanı sınırı aşıldı.');
        return $str;
    }
    private static function invalid(string $message,string $field='schema_json'): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }
}
