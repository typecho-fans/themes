<?php
/**
 * 站内搜索数据层（2026-11-29）：结果页（search.php）与即时面板（?sg-search= JSON）共用。
 *
 * 范围 = 已发布文章 + 独立页，碎语排除（与首页/归档同一规则）；密码保护内容不进搜索。
 * Typecho 核心搜索只查 post（Widget_Archive::searchHandle），独立页由本层补齐，
 * 所以结果页不走主循环，直接消费这里的查询结果。
 *
 * title / text 拆成两条单占位符查询再合并去重 —— where() 多占位符绑定在各版本
 * 行为不一（fields.php sg_notes_cid_set 的教训），单值绑定是全站验证过的写法。
 */
if (!defined('__TYPECHO_ROOT_DIR__')) exit;


/** 关键词规范化：压缩空白、限长 40 字；非法返回空串。 */
function sg_search_keywords(string $raw): string
{
    $kw = trim(preg_replace('/\s+/u', ' ', $raw) ?? $raw);
    if ($kw === '' || mb_strlen($kw, 'UTF-8') > 40) {
        return '';
    }
    return $kw;
}

/**
 * 命中行（cid/title/slug/type/created/text），按时间倒序。
 * 空格按核心搜索同款语义拆成多段 LIKE（str_replace(' ', '%')）。
 *
 * @return array<int,array<string,mixed>>
 */
function sg_search_rows(string $keywords, int $limit): array
{
    $kw = sg_search_keywords($keywords);
    if ($kw === '') {
        return [];
    }
    $limit = max(1, min(200, $limit));
    try {
        $db = \Typecho\Db::get();
        $like = '%' . str_replace(' ', '%', $kw) . '%';
        $now = (int) (sg_options()->time ?? time());
        /* 碎语隔离与 sg_adjacent_post 同款：预取 cid 整数集合再 NOT IN。
           不能把 NOT IN 子查询塞进查询 builder 的 where()——builder 会把子查询里的
           SELECT/FROM 当标识符加引号，SQLite 直接语法错误（2026-11-29 沙箱实测）。 */
        $skip = array_values(array_filter(array_map('intval', array_merge(sg_note_cids(), sg_chatter_tag_cids()))));
        $base = $db->select('cid', 'title', 'slug', 'type', 'created', 'text')->from('table.contents')
            ->where('status = ?', 'publish')
            ->where("type IN ('post', 'page')")
            ->where('(password IS NULL OR password = \'\')')
            ->where('created < ?', $now);
        if ($skip) {
            $base->where('cid NOT IN (' . implode(',', $skip) . ')');
        }
        $base->order('created', \Typecho\Db::SORT_DESC)->limit($limit);
        $titleRows = $db->fetchAll((clone $base)->where('title LIKE ?', $like));
        $textRows = $db->fetchAll((clone $base)->where('text LIKE ?', $like));

        $merged = [];
        foreach (array_merge($titleRows, $textRows) as $row) {
            $cid = (int) ($row['cid'] ?? 0);
            if ($cid > 0) {
                $merged[$cid] = $row;
            }
        }
        $merged = array_values($merged);
        usort($merged, static fn(array $a, array $b): int => (int) $b['created'] <=> (int) $a['created']);
        return array_slice($merged, 0, $limit);
    } catch (\Throwable $e) {
        return [];
    }
}

/** 单条结果的永久链接：路由缺失时回落 /archives/<cid>/（与首页直查同款兜底）。 */
function sg_search_permalink(array $row): string
{
    $options = sg_options();
    $index = is_object($options) ? (string) $options->index : '/';
    $cid = (int) ($row['cid'] ?? 0);
    try {
        $path = (string) \Typecho\Router::url((string) ($row['type'] ?? 'post'), [
            'cid'     => $cid,
            'slug'    => (string) ($row['slug'] ?? ''),
            'created' => (int) ($row['created'] ?? 0),
            'type'    => (string) ($row['type'] ?? 'post'),
        ]);
        if ($path !== '' && $path !== '#' && !str_contains($path, '{')) {
            return (string) \Typecho\Common::url($path, $index);
        }
    } catch (\Throwable $e) {
        // 落到兜底
    }
    return rtrim($index, '/') . '/archives/' . $cid . '/';
}

/**
 * 命中行 → sg_feature_card_html() 卡片字段（组装方式与 sg_home_articles 同源：
 * description 自定义字段优先做引号摘要，封面取 cover 字段，分类/标签全部可点）。
 *
 * @param array<int,array<string,mixed>> $rows
 * @return array<int,array<string,mixed>>
 */
function sg_search_cards(array $rows): array
{
    if (!$rows) {
        return [];
    }
    try {
        $db = \Typecho\Db::get();
        $p = $db->getPrefix();
        $in = implode(',', array_map(static fn(array $row): int => (int) ($row['cid'] ?? 0), $rows));
        $fields = [];
        $stickyMap = [];
        foreach ($db->fetchAll("SELECT cid, name, str_value, int_value FROM {$p}fields WHERE cid IN ({$in})") as $f) {
            $cid = (int) ($f['cid'] ?? 0);
            if ($cid <= 0) {
                continue;
            }
            $name = (string) ($f['name'] ?? '');
            $str = (string) ($f['str_value'] ?? '');
            if ($name !== '' && $str !== '') {
                $fields[$cid][$name] = $str;
            }
            if ($name === 'sticky') {
                $level = (int) ($f['int_value'] ?? 0) > 0 ? (int) $f['int_value'] : (int) $str;
                if ($level > 0) {
                    $stickyMap[$cid] = $level;
                }
            }
        }
        $cats = [];
        $catSlugs = [];
        foreach ($db->fetchAll("SELECT r.cid, m.name, m.slug FROM {$p}relationships r INNER JOIN {$p}metas m ON m.mid = r.mid WHERE r.cid IN ({$in}) AND m.type = 'category'") as $c) {
            $cid = (int) ($c['cid'] ?? 0);
            $name = trim((string) ($c['name'] ?? ''));
            if ($cid > 0 && $name !== '') {
                $cats[$cid][] = $name;
                $catSlugs[$cid][] = (string) ($c['slug'] ?? '');
            }
        }
        $tags = [];
        $tagSlugs = [];
        foreach ($db->fetchAll("SELECT r.cid, m.name, m.slug FROM {$p}relationships r INNER JOIN {$p}metas m ON m.mid = r.mid WHERE r.cid IN ({$in}) AND m.type = 'tag'") as $t) {
            $cid = (int) ($t['cid'] ?? 0);
            $name = trim((string) ($t['name'] ?? ''));
            if ($cid > 0 && $name !== '') {
                $tags[$cid][] = $name;
                $tagSlugs[$cid][] = (string) ($t['slug'] ?? '');
            }
        }

        $options = sg_options();
        $fallbackCover = (string) sg_opt('sgDefaultCover', sg_theme_url('dist/img/cover-default.svg'));
        $metaLink = static function (string $type, array $names, array $slugs) use ($options): array {
            $out = [];
            foreach ($names as $i => $name) {
                $row = ['name' => (string) $name, 'url' => ''];
                $slug = (string) ($slugs[$i] ?? '');
                if ($slug !== '') {
                    try {
                        $u = \Typecho\Router::url($type, [
                            'slug' => $slug, 'dir' => '', 'category' => $slug, 'directory' => '',
                        ], (string) $options->index);
                        if ($u !== '#' && !str_contains($u, '{')) {
                            $row['url'] = $u;
                        }
                    } catch (\Throwable $e) {
                        $row['url'] = '';
                    }
                }
                $out[] = $row;
            }
            return $out;
        };

        $out = [];
        foreach ($rows as $row) {
            $cid = (int) ($row['cid'] ?? 0);
            if ($cid <= 0) {
                continue;
            }
            $text = (string) ($row['text'] ?? '');
            if (strncmp($text, '<!--markdown-->', 15) === 0) {
                $text = \Utils\Markdown::convert(substr($text, 15));
            }
            $own = $fields[$cid] ?? [];
            $quote = trim((string) ($own['description'] ?? ''));
            if ($quote === '') {
                $quote = sg_notes_excerpt($text);
            }
            if (mb_strlen($quote, 'UTF-8') > 48) {
                $quote = mb_substr($quote, 0, 48, 'UTF-8') . '…';
            }
            $stamp = (int) ($row['created'] ?? 0);
            $ago = sg_time_ago($stamp);
            $cover = trim((string) ($own['cover'] ?? ''));
            if ($cover === '') {
                $cover = $fallbackCover;
            }
            $out[] = [
                'url'      => sg_search_permalink($row),
                'cover'    => sg_media($cover),
                'quote'    => $quote,
                'title'    => trim((string) ($row['title'] ?? '')),
                'dateText' => $ago !== '' ? '发表于 ' . $ago : '发表于 ' . date('Y.m.d', sg_date_ts($stamp)),
                'cates'    => $metaLink('category', $cats[$cid] ?? [], $catSlugs[$cid] ?? []),
                'tagRows'  => $metaLink('tag', $tags[$cid] ?? [], $tagSlugs[$cid] ?? []),
                'sticky'   => $stickyMap[$cid] ?? 0,
            ];
        }
        return $out;
    } catch (\Throwable $e) {
        return [];
    }
}

/** 即时面板摘要：纯文本里围绕首个命中词截取窗口（前 24 后 40），没命中就取开头。 */
function sg_search_hit_excerpt(string $text, string $keywords): string
{
    if (strncmp($text, '<!--markdown-->', 15) === 0) {
        /* JSON 端点不允许 500：转换失败就退回原始文本剥标签 */
        try {
            $text = \Utils\Markdown::convert(substr($text, 15));
        } catch (\Throwable $e) {
            $text = substr($text, 15);
        }
    }
    $plain = preg_replace('/<!--.*?-->/s', ' ', $text) ?? $text;
    $plain = strip_tags($plain);
    $plain = trim(preg_replace('/\s+/u', ' ', $plain) ?? $plain);
    if ($plain === '') {
        return '';
    }
    $len = mb_strlen($plain, 'UTF-8');
    $needle = explode(' ', $keywords)[0];
    $pos = $needle !== '' ? mb_stripos($plain, $needle, 0, 'UTF-8') : false;
    $start = $pos === false ? 0 : max(0, $pos - 24);
    $slice = mb_substr($plain, $start, 64, 'UTF-8');
    return ($start > 0 ? '…' : '') . $slice . ($start + 64 < $len ? '…' : '');
}

/** 完整结果页地址：优先路由 /search/<kw>，路由缺失回落 ?s=（核心会 302 到搜索路由）。 */
function sg_search_page_url(string $keywords): string
{
    $options = sg_options();
    $index = is_object($options) ? (string) $options->index : '/';
    try {
        $path = (string) \Typecho\Router::url('search', ['keywords' => urlencode($keywords)]);
        if ($path !== '' && $path !== '#' && !str_contains($path, '{')) {
            return (string) \Typecho\Common::url($path, $index);
        }
    } catch (\Throwable $e) {
        // 落到 ?s= 兜底
    }
    return rtrim($index, '/') . '/?s=' . urlencode($keywords);
}

/**
 * 即时搜索只读端点：GET /?sg-search=<关键词>，返回 JSON（最多 10 条 + more 标记）。
 * 安全头与方法限制照抄 sg_sidebar_dispatch；无需登录，长度与条数在服务端兜底。
 */
function sg_search_dispatch(): void
{
    if (!isset($_GET['sg-search']) || !is_string($_GET['sg-search'])) {
        return;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
        http_response_code(405);
        try { \Typecho\Response::getInstance()->setStatus(405); } catch (\Throwable $e) {}
        header('Allow: GET, HEAD');
        echo '{"ok":false,"error":"method-not-allowed"}';
        exit;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
        exit;
    }
    $kw = sg_search_keywords((string) $_GET['sg-search']);
    if ($kw === '') {
        echo '{"ok":false,"error":"invalid-keywords"}';
        exit;
    }
    $rows = sg_search_rows($kw, 11);
    $more = count($rows) > 10;
    $items = [];
    foreach (array_slice($rows, 0, 10) as $row) {
        $items[] = [
            'title'   => trim((string) ($row['title'] ?? '')),
            'url'     => sg_search_permalink($row),
            'type'    => (string) ($row['type'] ?? 'post'),
            'date'    => date('Y.m.d', sg_date_ts((int) ($row['created'] ?? 0))),
            'excerpt' => sg_search_hit_excerpt((string) ($row['text'] ?? ''), $kw),
        ];
    }
    echo json_encode(['ok' => true, 'items' => $items, 'more' => $more], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
    exit;
}