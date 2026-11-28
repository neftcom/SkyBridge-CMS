<?php
require_once dirname(__DIR__).'/publication/media-contract.php';
return static fn(array $snapshot,bool $rendered): array=>cms_material_media_refs('scientific',$snapshot,$rendered);
