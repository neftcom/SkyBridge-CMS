<?php
// Test-only minimal PDF; byte offsets are derived from the actual objects.
function cms_test_pdf_fixture(): string {
    $pdf="%PDF-1.4\n";
    $objects=[
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 72 72] /Resources << >> >>'
    ];
    $offsets=[];
    foreach($objects as $i=>$object) {
        $offsets[]=strlen($pdf);$n=$i+1;
        $pdf.="$n 0 obj\n$object\nendobj\n";
    }
    $xref=strlen($pdf);$pdf.="xref\n0 4\n0000000000 65535 f \n";
    foreach($offsets as $offset) $pdf.=sprintf("%010d 00000 n \n",$offset);
    return $pdf."trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}
