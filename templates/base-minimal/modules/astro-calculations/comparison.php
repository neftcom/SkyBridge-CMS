<?php
$m=$block['data'];if(empty($m['form']['allowed'])||($m['comparison']===null&&$m['comparison_error']==='')) return;
$t=static fn(string $k)=>cms_h(cms_mt('astro-calculations',$k,$k));$h='cms_h';
?>
<section class="astro-result astro-comparison">
<h3><?=$t('comparison_title')?></h3>
<?php if($m['comparison_error']!==''): ?><p role="alert"><?=$t($m['comparison_error'])?></p><?php else: $c=$m['comparison']; ?>
<h4><?=$t('compare_'.$c['mode'])?></h4>
<p><?=$t('comparison_reference')?>: <?=$h($c['reference_utc'])?> · <?=$t('comparison_other')?>: <?=$h($c['other_utc'])?></p>
<p><?=$t('comparison_convention')?></p>
<?php if($c['ashtakuta']!==null): $k=$c['ashtakuta']; ?>
<h4><?=$t('ashtakuta_title')?></h4><p><?=$t('ashtakuta_help')?></p>
<?php if($k['state']!=='candidate'): ?><p role="status"><?=$t('koota_boundary_uncertain')?></p><?php else: ?>
<p><?=$t('ashtakuta_roles')?> · <?=cms_h($k['convention'])?></p>
<table><thead><tr><th scope="col"><?=$t('koota_factor')?></th><th scope="col"><?=$t('koota_reference_a')?></th><th scope="col"><?=$t('koota_other_a')?></th><th scope="col"><?=$t('koota_max')?></th></tr></thead><tbody>
<?php foreach($k['reference_as_a']['components'] as $i=>$r): ?><tr><th scope="row"><?=$t('koota_'.$r['key'])?></th><td><?=cms_h($r['half_points']/2)?></td><td><?=cms_h($k['other_as_a']['components'][$i]['half_points']/2)?></td><td><?=cms_h($r['max_half_points']/2)?></td></tr><?php endforeach; ?>
<tr><th scope="row"><?=$t('koota_total')?></th><td><?=cms_h($k['reference_as_a']['total_half_points']/2)?></td><td><?=cms_h($k['other_as_a']['total_half_points']/2)?></td><td>36</td></tr>
</tbody></table>
<details><summary><?=$t('koota_receipt')?></summary><textarea rows="10" readonly aria-label="<?=$t('koota_receipt')?>"><?=cms_h(json_encode($k,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES))?></textarea></details>
<?php endif; endif; ?>
<h4><?=$t('aspects')?></h4>
<?php if(!$c['aspects']): ?><p><?=$t('no_aspects')?></p><?php else: ?>
<table><thead><tr><?php foreach(['comparison_reference','comparison_other','aspect_angle','orb','phase'] as $k): ?><th scope="col"><?=$t($k)?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($c['aspects'] as $r): ?><tr><td><?=$t('body_'.$r['a'])?></td><td><?=$t('body_'.$r['b'])?></td><td><?=$h($r['aspect'])?>°</td><td><?=$h($r['orb'])?>°</td><td><?=$t('phase_'.$r['phase'])?></td></tr><?php endforeach; ?>
</tbody></table><?php endif; ?>
<h4><?=$t('comparison_overlay')?></h4><p><?=$t('houses')?>: <?=$t('choice_'.$c['reference_houses'])?></p>
<table><thead><tr><th><?=$t('body')?></th><th><?=$t('longitude')?></th><th><?=$t('house')?></th></tr></thead><tbody>
<?php foreach($c['overlay'] as $r): ?><tr><th scope="row"><?=$t('body_'.$r['body'])?></th><td><?=$h($r['longitude'])?>°</td><td><?=$h($r['house'])?></td></tr><?php endforeach; ?>
</tbody></table>
<?php endif; ?>
<?php if($m['compare_clear']!==''): ?><p><a href="<?=$h($m['compare_clear'])?>"><?=$t('comparison_clear')?></a></p><?php endif; ?>
</section>
