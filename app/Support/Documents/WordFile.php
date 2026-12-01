<?php

namespace App\Support\Documents;

/**
 * Turns a PDF view's HTML into a Word document (MHTML ".doc", which Word opens and saves like any document).
 * Images given as data: URIs (the agency logo) are embedded as parts of the file; DejaVu fonts become Windows fonts;
 * the PDF-only page settings are replaced by a Word page (A4, portrait or landscape); a fixed letterhead footer goes
 * to the end of the document, as Word has no fixed positions.
 */
class WordFile
{
    public static function fromHtml(string $html, string $orientation = 'portrait'): string
    {
        // PDF-only rules: page margins and fixed elements.
        $html = preg_replace('/@page\s*\{[^}]*\}/', '', $html);
        // Word processors read styles best on each element: copy the stylesheet onto the tags (borders, fonts, widths).
        $html = (new \TijsVerkoyen\CssToInlineStyles\CssToInlineStyles)->convert($html);
        $footer = '';
        if (preg_match('#<div style="position:fixed[^"]*">.*?</div>\s*(?:</div>)?#s', $html, $m)) {
            $html = str_replace($m[0], '', $html);
            $footer = preg_replace('/position:fixed;left:0;right:0;bottom:-?\d+px;/', 'margin-top:16px;', $m[0]);
        }
        $html = str_replace(['"DejaVu Serif"', "'DejaVu Serif'", 'DejaVu Serif'], "'Times New Roman'", $html);
        $html = str_replace(['"DejaVu Sans Mono"', "'DejaVu Sans Mono'"], "'Courier New'", $html);
        $html = str_replace(['"DejaVu Sans"', "'DejaVu Sans'", 'DejaVu Sans'], 'Arial', $html);

        // Embedded images.
        $parts = [];
        $html = preg_replace_callback('#src="data:(image/[a-z+.-]+);base64,([^"]+)"#i', function ($m) use (&$parts) {
            $name = 'image'.(count($parts) + 1).'.'.(explode('/', str_replace('+xml', '', $m[1]))[1] ?? 'png');
            $parts[] = ['type' => $m[1], 'name' => $name, 'data' => preg_replace('/\s+/', '', $m[2])];

            return 'src="'.$name.'"';
        }, $html);

        $land = $orientation === 'landscape';
        $page = '<style>@page WordSection1 { size: '.($land ? '841.9pt 595.3pt; mso-page-orientation: landscape' : '595.3pt 841.9pt')
            .'; margin: 36pt 36pt 36pt 36pt; } div.WordSection1 { page: WordSection1; } table { border-collapse: collapse; }</style>';
        $head = '<meta http-equiv="Content-Type" content="text/html; charset=utf-8">'
            .'<!--[if gte mso 9]><xml><w:WordDocument><w:View>Print</w:View><w:Zoom>100</w:Zoom></w:WordDocument></xml><![endif]-->'.$page;

        $html = preg_replace('#<html[^>]*>#i', '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" xmlns="http://www.w3.org/TR/REC-html40">', $html, 1);
        $html = preg_match('#<head[^>]*>#i', $html) ? preg_replace('#<head[^>]*>#i', '<head>'.$head, $html, 1) : str_replace('<html', '<head>'.$head.'</head><html', $html);
        $html = preg_replace('#<body([^>]*)>#i', '<body$1><div class="WordSection1">', $html, 1);
        $html = preg_replace('#</body>#i', $footer.'</div></body>', $html, 1);

        $boundary = '----=_ZPlus_'.md5($html);
        $out = "MIME-Version: 1.0\r\nContent-Type: multipart/related; boundary=\"{$boundary}\"; type=\"text/html\"\r\n\r\n"
            ."--{$boundary}\r\nContent-Type: text/html; charset=\"utf-8\"\r\nContent-Transfer-Encoding: base64\r\nContent-Location: file:///C:/document.htm\r\n\r\n"
            .chunk_split(base64_encode($html))."\r\n";
        foreach ($parts as $p) {
            $out .= "--{$boundary}\r\nContent-Type: {$p['type']}\r\nContent-Transfer-Encoding: base64\r\nContent-Location: file:///C:/{$p['name']}\r\n\r\n"
                .chunk_split($p['data'])."\r\n";
        }

        return $out."--{$boundary}--\r\n";
    }
}
