<?php
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once dirname(__DIR__).'/core/vendor-package.php';
try {
    if ($argc!==3||$argv[1]!=='review') throw new InvalidArgumentException('vendor-package.php review ZIP');
    $path=realpath($argv[2]);
    if ($path===false||!is_file($path)) throw new InvalidArgumentException('Vendor archive unavailable.');
    echo json_encode(cms_vendor_zip_review($path),JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),PHP_EOL;
} catch(Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
