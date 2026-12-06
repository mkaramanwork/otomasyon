<?php
namespace App\Support;

/** Minimal standards-compliant ZIP (store method) for XLSX generation without ext-zip.
 * All entries originate from server-created XML, never from uploaded archives.
 */
final class QdmsPortableZip
{
    public static function save(string $path, array $parts): void
    {
        if (count($parts)>128) throw new \RuntimeException('Excel paketi çok fazla bölüm içeriyor.');
        $handle=@fopen($path,'wb');
        if (!$handle) throw new \RuntimeException('Excel dosyası yazma izni bulunamadı.');
        $central=''; $offset=0; $count=0;
        try {
            foreach ($parts as $name=>$data) {
                $name=(string)$name; $data=(string)$data;
                if ($name==='' || strlen($name)>65535 || strlen($data)>50000000 || str_contains($name,'..')) {
                    throw new \RuntimeException('Excel paket bölümü geçersiz.');
                }
                $crc=crc32($data);$size=strlen($data);$length=strlen($name);
                // ZIP local header: version 2.0, no compression, no flags.
                $local=pack('VvvvvvVVVvv',0x04034b50,20,0,0,0,0,$crc,$size,$size,$length,0);
                self::write($handle,$local.$name.$data);
                $central.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,0,0,0,0,$crc,$size,$size,$length,0,0,0,0,0,$offset).$name;
                $offset+=strlen($local)+$length+$size;$count++;
            }
            if (strlen($central)>4000000) throw new \RuntimeException('Excel paket dizini çok büyük.');
            self::write($handle,$central);
            self::write($handle,pack('VvvvvVVv',0x06054b50,0,0,$count,$count,strlen($central),$offset,0));
        } catch (\Throwable $e) {
            fclose($handle); @unlink($path); throw $e;
        }
        fclose($handle);
    }
    private static function write($handle,string $text): void
    {
        $size=strlen($text);$position=0;
        while($position<$size) {
            $n=fwrite($handle,substr($text,$position,65536));
            if ($n===false||$n===0) throw new \RuntimeException('Excel dosyasına yazılamadı.');
            $position+=$n;
        }
    }
}
