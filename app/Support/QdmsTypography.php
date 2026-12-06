<?php
namespace App\Support;

final class QdmsTypography
{
    public static function normalize($input): array
    {
        $input = is_array($input) ? $input : [];
        $fonts = ['DejaVu Sans', 'Arial', 'Times New Roman', 'Georgia'];
        $font = (string)($input['font'] ?? 'DejaVu Sans');
        if (!in_array($font, $fonts, true)) $font = 'DejaVu Sans';
        $align = (string)($input['align'] ?? 'left');
        if (!in_array($align, ['left','center','right','justify'], true)) $align = 'left';
        $size = min(24, max(8, (int)($input['size'] ?? 10)));
        return ['font'=>$font, 'align'=>$align, 'size'=>$size, 'full_width'=>(bool)($input['full_width'] ?? true)];
    }
    public static function inline(array $block): string
    {
        $style=self::normalize($block['style'] ?? null);
        if (($block['type'] ?? '') === 'heading' && !array_key_exists('size', (array)($block['style'] ?? []))) {
            $level=min(4,max(1,(int)($block['level']??1)));
            $style['size']=[1=>14,2=>12,3=>11,4=>10][$level];
        }
        $font = str_replace("'", '', $style['font']);
        return "font-family:'{$font}',sans-serif;font-size:{$style['size']}pt;text-align:{$style['align']};".
            ($style['full_width'] ? 'width:100%;' : 'width:85%;');
    }
}
