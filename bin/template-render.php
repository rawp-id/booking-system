<?php
/**
 * bin/template-render.php - render satu halaman template dari content.default.json.
 *
 * Ini adalah implementasi referensi independen untuk menguji kontrak
 * data-cms-* tanpa database; engine produksi ada di src/TemplateRenderer.php.
 *
 * Pemakaian:
 *   php bin/template-render.php hotel home
 *   php bin/template-render.php hotel privacy --base=/b/sepoi/
 *   php bin/template-render.php hotel home --out=/tmp/home.html
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$args = $argv;
array_shift($args);

$options = [];
$positional = [];
foreach ($args as $arg) {
    if (str_starts_with($arg, '--')) {
        [$key, $value] = array_pad(explode('=', substr($arg, 2), 2), 2, true);
        $options[$key] = $value;
    } else {
        $positional[] = $arg;
    }
}

$templateId = $positional[0] ?? '';
$pageId = $positional[1] ?? 'home';
if ($templateId === '') {
    fwrite(STDERR, "Pemakaian: php bin/template-render.php <template-id> [page-id] [--base=/path/] [--out=file]\n");
    exit(1);
}

$dir = $root . '/templates/' . $templateId;
$manifest = json_decode((string)@file_get_contents($dir . '/template.json'), true);
$content = json_decode((string)@file_get_contents($dir . '/content.default.json'), true);
if (!is_array($manifest) || !is_array($content)) {
    fwrite(STDERR, "Template '$templateId' atau content.default.json tidak ditemukan.\n");
    exit(1);
}

$page = $manifest['pages'][$pageId] ?? null;
if (!is_array($page)) {
    fwrite(STDERR, "Halaman '$pageId' tidak ada di manifest.\n");
    exit(1);
}

$file = $dir . '/' . (string)$page['file'];
if (!is_file($file)) {
    fwrite(STDERR, "File halaman tidak ditemukan: $file\n");
    exit(1);
}

/* ===================== resolver ===================== */

function valueAt(array $data, string $path): mixed
{
    $cursor = $data;
    foreach (explode('.', $path) as $part) {
        if (!is_array($cursor) || !array_key_exists($part, $cursor)) {
            return null;
        }
        $cursor = $cursor[$part];
    }
    return $cursor;
}

function textValue(mixed $value): string
{
    if (is_bool($value)) {
        return $value ? '1' : '';
    }
    if (is_array($value)) {
        return '';
    }
    return (string)$value;
}

/** Sanitasi HTML rich text: hanya tag aman, tanpa event handler atau URL javascript:. */
function sanitizeHtml(string $html): string
{
    $allowed = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'h2', 'h3', 'h4',
        'blockquote', 'a', 'code', 'pre', 'hr', 'span', 'small'];
    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8" ?><div id="cms-root">' . $html . '</div>', LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    $xp = new DOMXPath($dom);
    $rootNode = $xp->query('//*[@id="cms-root"]')->item(0);
    if (!$rootNode) {
        return '';
    }

    $walk = static function (DOMNode $node) use (&$walk, $allowed): void {
        if ($node instanceof DOMElement) {
            $tag = strtolower($node->tagName);
            if (!in_array($tag, $allowed, true)) {
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed'], true)) {
                    $node->parentNode?->removeChild($node);
                    return;
                }
                // Tag lain dilepas, isinya dipertahankan.
                $parent = $node->parentNode;
                if ($parent) {
                    while ($node->firstChild) {
                        $parent->insertBefore($node->firstChild, $node);
                    }
                    $parent->removeChild($node);
                }
                return;
            }
            for ($i = $node->attributes->length - 1; $i >= 0; $i--) {
                $attr = $node->attributes->item($i);
                if (!$attr) {
                    continue;
                }
                $name = strtolower($attr->name);
                $isLink = in_array($name, ['href', 'src'], true);
                if (str_starts_with($name, 'on') || ($isLink && preg_match('/^\s*javascript:/i', $attr->value))) {
                    $node->removeAttribute($attr->name);
                    continue;
                }
                if ($tag === 'a' && !in_array($name, ['href', 'title', 'target', 'rel'], true)) {
                    $node->removeAttribute($attr->name);
                }
                if ($tag !== 'a' && !in_array($name, ['class'], true)) {
                    $node->removeAttribute($attr->name);
                }
            }
            if ($tag === 'a' && strtolower($node->getAttribute('target')) === '_blank') {
                $node->setAttribute('rel', 'noopener noreferrer');
            }
        }
        for ($child = $node->firstChild; $child; $child = $child->nextSibling) {
            $walk($child);
        }
    };
    foreach (iterator_to_array($rootNode->childNodes) as $child) {
        $walk($child);
    }

    $out = '';
    foreach ($rootNode->childNodes as $child) {
        $out .= $dom->saveHTML($child);
    }
    return $out;
}

function resolveJsonLd(mixed $node, array $content): mixed
{
    if (is_array($node)) {
        $out = [];
        foreach ($node as $key => $value) {
            $out[$key] = resolveJsonLd($value, $content);
        }
        return $out;
    }
    if (!is_string($node) || !str_starts_with($node, '$')) {
        return $node;
    }
    $raw = substr($node, 1);
    $type = 'raw';
    $path = $raw;
    if (preg_match('/^(number|bool|raw):(.+)$/', $raw, $m)) {
        $type = $m[1];
        $path = $m[2];
    }
    $value = valueAt($content, $path);
    if ($type === 'number') {
        return is_numeric($value) ? (float)$value : 0;
    }
    if ($type === 'bool') {
        return (bool)$value;
    }
    return $value;
}

function processNode(DOMElement $el, array $data, array $manifest, ?string $base): void
{
    $get = static fn(string $path): mixed => valueAt($data, $path);

    if ($el->hasAttribute('data-cms-if')) {
        $value = $get($el->getAttribute('data-cms-if'));
        if ($value === null || (is_string($value) && trim($value) === '') || $value === []) {
            $el->parentNode?->removeChild($el);
            return;
        }
    }

    if ($el->hasAttribute('data-cms-text')) {
        $el->textContent = textValue($get($el->getAttribute('data-cms-text')));
    }
    if ($el->hasAttribute('data-cms-html')) {
        while ($el->firstChild) {
            $el->removeChild($el->firstChild);
        }
        $fragment = sanitizeHtml(textValue($get($el->getAttribute('data-cms-html'))));
        if ($fragment !== '') {
            $tmp = new DOMDocument();
            libxml_use_internal_errors(true);
            $tmp->loadHTML('<?xml encoding="utf-8" ?><div>' . $fragment . '</div>', LIBXML_NOWARNING | LIBXML_NOERROR);
            libxml_clear_errors();
            $wrap = $tmp->getElementsByTagName('div')->item(0);
            if ($wrap) {
                foreach (iterator_to_array($wrap->childNodes) as $child) {
                    $el->appendChild($el->ownerDocument->importNode($child, true));
                }
            }
        }
    }

    foreach (['src' => 'data-cms-src', 'srcset' => 'data-cms-srcset', 'alt' => 'data-cms-alt'] as $attr => $marker) {
        if ($el->hasAttribute($marker)) {
            $el->setAttribute($attr, textValue($get($el->getAttribute($marker))));
        }
    }

    if ($el->hasAttribute('data-cms-href')) {
        $href = textValue($get($el->getAttribute('data-cms-href')));
        $prefix = $el->getAttribute('data-cms-href-prefix');
        if ($href !== '' && $prefix !== '' && !str_starts_with($href, $prefix)) {
            $href = $prefix . $href;
        }
        $el->setAttribute('href', $href);
    }

    if ($el->hasAttribute('data-cms-attr')) {
        foreach (explode(';', $el->getAttribute('data-cms-attr')) as $pair) {
            $pair = trim($pair);
            if ($pair === '' || !str_contains($pair, '=')) {
                continue;
            }
            [$name, $path] = array_map('trim', explode('=', $pair, 2));
            $el->setAttribute($name, textValue($get($path)));
        }
    }

    if ($el->hasAttribute('data-cms-page')) {
        $target = $manifest['pages'][$el->getAttribute('data-cms-page')] ?? null;
        if (is_array($target)) {
            $prefix = $base ?? '';
            $route = (string)($target['route'] ?? '');
            if ($route === '') {
                $el->setAttribute('href', $prefix === '' ? (string)$target['file'] : rtrim($prefix, '/') . '/');
            } else {
                $el->setAttribute('href', $prefix === '' ? (string)$target['file'] : rtrim($prefix, '/') . '/' . ltrim($route, '/'));
            }
        }
    }
}

function processList(DOMElement $container, array $content, array $manifest, ?string $base): void
{
    $listPath = $container->getAttribute('data-cms-list');
    $items = valueAt($content, $listPath);
    if (!is_array($items)) {
        $items = [];
    }

    $prototype = null;
    foreach ($container->childNodes as $child) {
        if ($child instanceof DOMElement && $child->hasAttribute('data-cms-item')) {
            $prototype = $child;
            break;
        }
    }
    if ($prototype === null) {
        foreach ($container->getElementsByTagName('*') as $child) {
            if ($child instanceof DOMElement && $child->hasAttribute('data-cms-item')) {
                $prototype = $child;
                break;
            }
        }
    }
    if ($prototype === null) {
        return;
    }

    $prototype = $prototype->cloneNode(true);
    while ($container->firstChild) {
        $container->removeChild($container->firstChild);
    }

    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        /** @var DOMElement $clone */
        $clone = $prototype->cloneNode(true);
        $clone->removeAttribute('data-cms-item');
        foreach (iterator_to_array($clone->getElementsByTagName('*')) as $node) {
            if ($node instanceof DOMElement) {
                processNode($node, $item, $manifest, $base);
            }
        }
        processNode($clone, $item, $manifest, $base);
        $container->appendChild($clone);
    }
}

function processOptions(DOMElement $select, array $content, array $manifest, ?string $base): void
{
    $listPath = $select->getAttribute('data-cms-options');
    $items = valueAt($content, $listPath);
    if (!is_array($items)) {
        $items = [];
    }
    $valueField = $select->getAttribute('data-cms-option-value') ?: 'name';
    $labelField = $select->getAttribute('data-cms-option-label') ?: $valueField;
    $keepFirst = $select->hasAttribute('data-cms-options-keep-first');

    $first = null;
    if ($keepFirst) {
        $firstOption = $select->getElementsByTagName('option')->item(0);
        if ($firstOption instanceof DOMElement) {
            $first = $firstOption->cloneNode(true);
        }
    }
    while ($select->firstChild) {
        $select->removeChild($select->firstChild);
    }
    if ($first !== null) {
        if ($first instanceof DOMElement) {
            processNode($first, $content, $manifest, $base);
            foreach ($first->getElementsByTagName('*') as $node) {
                if ($node instanceof DOMElement) {
                    processNode($node, $content, $manifest, $base);
                }
            }
        }
        $select->appendChild($first);
    }
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $value = textValue($item[$valueField] ?? '');
        $label = textValue($item[$labelField] ?? $value);
        $option = $select->ownerDocument->createElement('option');
        $option->setAttribute('value', $value);
        $option->textContent = $label;
        $select->appendChild($option);
    }
}

/* ===================== render ===================== */

$html = (string)file_get_contents($file);
$dom = new DOMDocument();
libxml_use_internal_errors(true);
$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
libxml_clear_errors();
$dom->encoding = 'UTF-8';
$xp = new DOMXPath($dom);
$base = isset($options['base']) && is_string($options['base']) ? $options['base'] : null;

$all = [];
foreach ($xp->query('//*[@data-cms-text or @data-cms-html or @data-cms-href or @data-cms-src or @data-cms-srcset or @data-cms-alt or @data-cms-attr or @data-cms-page or @data-cms-if or @data-cms-options]') as $node) {
    if ($node instanceof DOMElement) {
        $all[] = $node;
    }
}

// Pass 1: elemen di luar repeater.
foreach ($all as $el) {
    if ($xp->query('ancestor::*[@data-cms-list]', $el)->length > 0) {
        continue;
    }
    if ($el->hasAttribute('data-cms-options')) {
        processOptions($el, $content, $manifest, $base);
    }
    processNode($el, $content, $manifest, $base);
}

// Pass 2: repeater.
foreach ($xp->query('//*[@data-cms-list]') as $container) {
    if ($container instanceof DOMElement) {
        processList($container, $content, $manifest, $base);
    }
}

// Pass 3: JSON-LD.
if (isset($manifest['jsonld'])) {
    $jsonld = resolveJsonLd($manifest['jsonld'], $content);
    foreach ($xp->query('//script[@data-cms-jsonld]') as $script) {
        $script->textContent = json_encode($jsonld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}

$output = $dom->saveHTML();
$output = preg_replace('~<!--\?xml.*?\?-->~', '', $output) ?? $output;
$output = preg_replace('~<\?xml.*?\?>~', '', $output) ?? $output;

if (!empty($options['out']) && is_string($options['out'])) {
    file_put_contents($options['out'], $output);
    echo "Ditulis: {$options['out']}\n";
} else {
    echo $output;
}
