<?php
// Map complete legacy sections on first use; authored tab bodies stay in the page record.
function sps_site_seed_sections($html, $titles, $headingTabs) {
    $tabs = [];
    foreach ($titles as $key => $title) {
        $tabs[$key] = ['id' => $key, 'title' => $title, 'html' => ''];
    }
    $first = array_key_first($tabs);
    // The original files contain top-level paragraphs, headings and lists. Keep a
    // complex author-provided layout together rather than splitting its containers.
    if (preg_match('~<(?:div|section|article|table|blockquote|figure|pre|script|style)\b~i', $html)) {
        $tabs[$first]['html'] = $html;
        return $tabs;
    }
    $current = $first;
    foreach (preg_split('~(?=<h2\b)~i', $html) as $part) {
        if (preg_match('~^<h2\b[^>]*>(.*?)</h2>~is', $part, $m)) {
            $heading = rtrim(trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')), ':');
            $current = $headingTabs[$heading] ?? $current;
        }
        $tabs[$current]['html'] .= $part;
    }
    return $tabs;
}

function sps_site_seed_council_links($html) {
    if ($html === '' || !defined('DR') || !class_exists('Page')) return $html;
    $settings = sps_module_settings('experts');
    $pageId = $settings['id_page'];
    if (!Page::exists($pageId)) return $html;
    $page = new Page($pageId);
    $dir = sps_data_root().'/modules/experts';
    if ($page->show !== '1' || $page->module !== 'experts' || !is_file($dir.'/list.dat')) return $html;
    $profiles = [];
    foreach (file($dir.'/list.dat', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $row) {
        [$id, $name] = array_pad(explode('^', $row, 3), 2, '');
        if (!System::validPath($id) || !is_file($dir.'/cfg-'.$id.'.dat')) continue;
        if (!preg_match('/^([\p{L}-]+)\s+(\p{L})[\p{L}-]+\s+(\p{L})[\p{L}-]+$/u', trim($name), $m)) continue;
        $key = $m[1].' '.$m[2].'.'.$m[3].'.';
        $profiles[$key][] = '/'.rawurlencode($pageId).'/'.rawurlencode($id);
    }
    return preg_replace_callback('~(<li\b[^>]*>\s*)([\p{L}-]+\s+\p{L}\.\s*\p{L}\.)(?=\s*,)~u',
        static function ($m) use ($profiles) {
            $key = preg_replace('/\.\s+/u', '.', preg_replace('/\s+/u', ' ', $m[2]));
            $hits = $profiles[$key] ?? [];
            if (count($hits) !== 1) return $m[0];
            return $m[1].'<a href="'.$hits[0].'">'.$m[2].'</a>';
        }, $html);
}

function sps_site_seed_services($html) {
    // The six IDs are link targets from the homepage, independent of list order.
    $labels = [
        1 => ['Научно-техническое сопровождение', 'Научно-техническое сопровождение'],
        2 => ['Инженерное проектирование', 'Инженерное проектирование'],
        3 => ['Геомеханическое моделирование', 'Моделирование и расчеты'],
        4 => ['Экспертиза промышленной безопасности', 'Экспертиза промышленной безопасности'],
        5 => ['Геофизические изыскания', 'Изыскания и обследования'],
        6 => ['Аудит и консалтинг', 'Аудит и консалтинг']
    ];
    $found = [];
    $html = preg_replace_callback('~<li>([^<]+)</li>~u', static function ($m) use ($labels, &$found) {
        $plain = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        foreach ($labels as $id => [$prefix]) {
            if (!isset($found[$id]) && str_starts_with($plain, $prefix)) {
                $found[$id] = true;
                return '<li id="service-'.$id.'">'.$m[1].'</li>';
            }
        }
        return $m[0];
    }, $html);
    $extra = '';
    foreach ($labels as $id => [, $name]) {
        if (!isset($found[$id]) && !preg_match('~\bid=["\']service-'.$id.'["\']~i', $html)) {
            $extra .= '<li id="service-'.$id.'">'.$name.'</li>';
        }
    }
    if ($extra !== '') {
        $listEnd = strripos($html, '</ul>');
        $html = $listEnd === false ? $html.'<ul>'.$extra.'</ul>' : substr_replace($html, $extra, $listEnd, 0);
    }
    if (defined('DR') && class_exists('Page') && Page::exists('services')) {
        $legacy = new Page('services');
        if ($legacy->show === '1') $html .= '<p><a href="/services">Полный перечень работ и услуг</a></p>';
    }
    return $html;
}

function sps_site_without_legacy_licenses(string $html): string {
    return preg_replace('~<details\b[^>]*>\s*<summary>Лицензии и разрешительные документы</summary>\s*<ul>.*?</ul>\s*</details>|<h2\b[^>]*>Лицензии и разрешительные документы</h2>\s*<ul>.*?</ul>~su','',$html) ?? $html;
}
function sps_site_section_seed($id, $html) {
    if ($id === 'company') {
        $tabs = sps_site_seed_sections($html,
            ['about' => 'О нас', 'services' => 'Услуги', 'specialists' => 'Специалисты', 'council' => 'НТС', 'documents' => 'Документы'],
            ['Научная основа и кадровый потенциал' => 'specialists', 'Научные школы и преемственность' => 'specialists',
             'Научно-технический совет (НТС)' => 'council', 'Лицензии и разрешительные документы' => 'documents',
             'Компетенции' => 'services', 'Документы' => 'documents']);
        $tabs['documents']['html']=sps_site_without_legacy_licenses($tabs['documents']['html']);
        $tabs['services']['html'] = sps_site_seed_services($tabs['services']['html']);
        $tabs['council']['html'] = sps_site_seed_council_links($tabs['council']['html']);
        // The imported council has three independent heading/list pairs. Keep edited layouts intact.
        $tabs['council']['html']=preg_replace_callback('~<h3>([^<]+?):?</h3>\s*(<ul>.*?</ul>)~su',
            static fn($m)=>'<details class="sps-fold"><summary>'.rtrim($m[1],':').'</summary>'.$m[2].'</details>', $tabs['council']['html']);
        return array_values($tabs);
    }
    if ($id === 'laboratory') {
        $tabs = sps_site_seed_sections($html,
            ['overview' => 'Обзор', 'objects' => 'Объекты контроля', 'methods' => 'Методы контроля',
             'activity' => 'Виды деятельности', 'documents' => 'Документы'],
            ['Объекты контроля' => 'objects', 'Виды (методы) контроля' => 'methods',
             'Методы контроля' => 'methods', 'Виды деятельности' => 'activity', 'Документы' => 'documents']);
        // Enhance the original single-paragraph certificate description without hiding later authored content.
        $old=$tabs['overview']['html'];
        if (preg_match('~^\s*<p>На базе ООО [^<]+Свидетельство об аттестации[^<]+Действительно с ([^<]+?) до ([^<]+?)\.\)\.</p>\s*$~uD',$old,$dates)
            && preg_match('~№ (ЛНК-[А-ЯA-Z0-9-]+)~u',$old,$number)) {
            $tabs['overview']['html']='<h2>О лаборатории</h2><p>Лаборатория СПС-Экспертизы проводит неразрушающий контроль оборудования, зданий и сооружений.</p>'
                .'<p><strong>Свидетельство № '.htmlspecialchars($number[1]).'</strong><br>Срок по свидетельству: с '.htmlspecialchars($dates[1]).' до '.htmlspecialchars($dates[2]).'.</p>'
                .'<details><summary>Сведения об аттестации</summary>'.$old.'</details>';
        }
        $old=$tabs['methods']['html'];
        if (preg_match('~^\s*<h2>[^<]+</h2>\s*<ul>((?:\s*<li>[^<]+</li>)+)\s*</ul>\s*$~usD',$old,$list)) {
            preg_match_all('~<li>([^<]+)</li>~u',$list[1],$matches);
            $rows='';
            foreach ($matches[1] as $entry) {
                if (!preg_match('~^(.+?)\s*\((.+?)\)(.*)$~u',$entry,$m)) {$rows='';break;}
                $rows.='<tr><td>'.$m[1].'</td><td>'.$m[2].ltrim($m[3],':').'</td></tr>';
            }
            if ($rows!=='') $tabs['methods']['html']='<table><thead><tr><th>Метод контроля</th><th>Обозначение и область контроля</th></tr></thead><tbody>'.$rows.'</tbody></table>';
        }
        return array_values($tabs);
    }
    if ($id === 'expertise') {
        $tabs = sps_site_seed_sections($html,
            ['overview' => 'Обзор', 'procedure' => 'Порядок проведения', 'materials' => 'Что предоставить', 'documents' => 'Документы'],
            ['Порядок проведения' => 'procedure', 'Что предоставить' => 'materials', 'Документы' => 'documents']);
        return array_values($tabs);
    }
    return [];
}
