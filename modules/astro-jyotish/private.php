<?php
// SPDX-License-Identifier: MIT
function mod_astro_jyotish__changes(array $first,array $second): array {
    return cms_birth_chart_changes($first,$second,static fn(string $degrees):array=>
        cms_core_api_call('block.geometry.normalize',['degrees'=>$degrees],null,1));
}
