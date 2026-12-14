<?php

// Generate a one-page fixture without introducing a PDF library into either app.
function fixturePdf(int $count): string
{
    $stream = "BT /F1 16 Tf 32 100 Td (Count: {$count}) Tj ET\n";
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 200] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        "<< /Length ".strlen($stream)." >>\nstream\n".$stream."endstream",
    ];
    $pdf = "%PDF-1.4\n";
    $xref = "xref\n0 6\n0000000000 65535 f \n";
    foreach ($objects as $index => $object) {
        $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
        $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
    }
    return $pdf.$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
}
