<?php
/**
 * src/TemplateRenderer.php - render server-side konten ke markup template.
 *
 * Renderer hanya mengganti nilai pada penanda data-cms-*; struktur HTML,
 * class, dan CSS tetap milik template. Ini adalah implementasi produksi dari
 * kontrak yang diuji bin/template-render.php.
 */
declare(strict_types=1);

namespace App;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use RuntimeException;

class TemplateRenderer
{
    public function render(string $templateId, string $pageId, array $content, string $base = ''): string
    {
        Forms::beginDocument();
        $manifest = Templates::get($templateId);
        if (!$manifest) {
            throw new RuntimeException('Template tidak ditemukan.');
        }
        $page = $manifest['pages'][$pageId] ?? null;
        if (!is_array($page)) {
            throw new RuntimeException('Halaman template tidak ditemukan.');
        }
        $file = Templates::pageFile($templateId, $pageId);
        if ($file === null || !is_file($file)) {
            throw new RuntimeException('File halaman template tidak ditemukan.');
        }

        $html = (string)file_get_contents($file);
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        $dom->encoding = 'UTF-8';
        $xp = new DOMXPath($dom);

        $selector = '//*[@data-cms-text or @data-cms-html or @data-cms-href or @data-cms-src or @data-cms-srcset or @data-cms-alt or @data-cms-attr or @data-cms-page or @data-cms-if or @data-cms-options]';
        $nodes = [];
        foreach ($xp->query($selector) as $node) {
            if ($node instanceof DOMElement) {
                $nodes[] = $node;
            }
        }

        // Pass 1: elemen di luar repeater.
        foreach ($nodes as $el) {
            if ($xp->query('ancestor::*[@data-cms-list]', $el)->length > 0) {
                continue;
            }
            if ($el->hasAttribute('data-cms-options')) {
                $this->processOptions($el, $content, $manifest, $base);
            }
            $this->processNode($el, $content, $manifest, $base);
        }

        // Pass 2: repeater.
        foreach ($xp->query('//*[@data-cms-list]') as $container) {
            if ($container instanceof DOMElement) {
                $this->processList($container, $content, $manifest, $base);
            }
        }

        // Pass 3: form builder. Penanda <div data-cms-form="kunci"></div>
        // diisi markup formulir yang disusun admin.
        foreach ($xp->query('//*[@data-cms-form]') as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }
            $html = Forms::render(trim($node->getAttribute('data-cms-form')));
            if ($html === '') {
                $node->parentNode?->removeChild($node);
                continue;
            }
            $node->removeAttribute('data-cms-form');
            while ($node->firstChild) {
                $node->removeChild($node->firstChild);
            }
            $this->appendHtml($node, $html);
        }
        // Gaya formulir ikut disuntikkan di dalam fragmen; pindahkan ke <head>
        // agar HTML tetap valid dan tidak menimpa gaya template.
        $head = $xp->query('//head')->item(0);
        if ($head instanceof DOMElement) {
            foreach ($xp->query('//style[@data-cms-form-style]') as $styleNode) {
                if ($styleNode instanceof DOMElement && $styleNode->parentNode !== $head) {
                    $head->appendChild($styleNode);
                }
            }
        }

        // Pass 4: JSON-LD dari manifest.
        if (isset($manifest['jsonld'])) {
            $jsonld = $this->resolveJsonLd($manifest['jsonld'], $content);
            $json = json_encode($jsonld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            foreach ($xp->query('//script[@data-cms-jsonld]') as $script) {
                if ($script instanceof DOMNode) {
                    $script->textContent = $json ?: '{}';
                }
            }
        }

        $output = $dom->saveHTML();
        $output = preg_replace('~<!--\?xml.*?\?-->~', '', $output) ?? $output;
        $output = preg_replace('~<\?xml.*?\?>~', '', $output) ?? $output;
        return $output;
    }

    private function processNode(DOMElement $el, array $data, array $manifest, string $base): void
    {
        if ($el->hasAttribute('data-cms-if')) {
            $value = Templates::valueAt($data, $el->getAttribute('data-cms-if'));
            if ($value === null || (is_string($value) && trim($value) === '') || $value === []) {
                $el->parentNode?->removeChild($el);
                return;
            }
        }

        if ($el->hasAttribute('data-cms-text')) {
            $el->textContent = $this->textValue(Templates::valueAt($data, $el->getAttribute('data-cms-text')));
        }
        if ($el->hasAttribute('data-cms-html')) {
            while ($el->firstChild) {
                $el->removeChild($el->firstChild);
            }
            $fragment = $this->sanitizeHtml($this->textValue(Templates::valueAt($data, $el->getAttribute('data-cms-html'))));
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
                $value = $this->textValue(Templates::valueAt($data, $el->getAttribute($marker)));
                if ($attr !== 'alt') {
                    $value = $this->safeUrl($value);
                }
                if ($value === '' && $attr !== 'alt') {
                    $el->removeAttribute($attr);
                    continue;
                }
                $el->setAttribute($attr, $value);
            }
        }

        if ($el->hasAttribute('data-cms-href')) {
            $href = $this->textValue(Templates::valueAt($data, $el->getAttribute('data-cms-href')));
            $prefix = $el->getAttribute('data-cms-href-prefix');
            if ($href !== '' && $prefix !== '' && !str_starts_with($href, $prefix)) {
                $href = $prefix . $href;
            }
            $el->setAttribute('href', $this->safeUrl($href));
        }

        if ($el->hasAttribute('data-cms-attr')) {
            foreach (explode(';', $el->getAttribute('data-cms-attr')) as $pair) {
                $pair = trim($pair);
                if ($pair === '' || !str_contains($pair, '=')) {
                    continue;
                }
                [$name, $path] = array_map('trim', explode('=', $pair, 2));
                if ($name === '' || $path === '' || str_starts_with(strtolower($name), 'on') || strtolower($name) === 'srcdoc') {
                    continue;
                }
                $value = $this->textValue(Templates::valueAt($data, $path));
                if (in_array(strtolower($name), ['href', 'src', 'action', 'formaction'], true)) {
                    $value = $this->safeUrl($value);
                }
                $el->setAttribute($name, $value);
            }
        }

        if ($el->hasAttribute('data-cms-page')) {
            $pageId = $el->getAttribute('data-cms-page');
            if (isset($manifest['pages'][$pageId])) {
                $el->setAttribute('href', Templates::pageUrl((string)$manifest['id'], $pageId, $base));
            }
        }
    }

    private function appendHtml(DOMElement $el, string $html): void
    {
        if ($html === '') {
            return;
        }
        $tmp = new DOMDocument();
        libxml_use_internal_errors(true);
        $tmp->loadHTML('<?xml encoding="utf-8" ?><div id="cms-fragment">' . $html . '</div>', LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        $tmpXp = new DOMXPath($tmp);
        $wrap = $tmpXp->query('//*[@id="cms-fragment"]')->item(0);
        if ($wrap) {
            foreach (iterator_to_array($wrap->childNodes) as $child) {
                $el->appendChild($el->ownerDocument->importNode($child, true));
            }
        }
    }

    private function processList(DOMElement $container, array $content, array $manifest, string $base): void
    {
        $items = Templates::valueAt($content, $container->getAttribute('data-cms-list'));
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
                    $this->processNode($node, $item, $manifest, $base);
                }
            }
            $this->processNode($clone, $item, $manifest, $base);
            $container->appendChild($clone);
        }
    }

    private function processOptions(DOMElement $select, array $content, array $manifest, string $base): void
    {
        $items = Templates::valueAt($content, $select->getAttribute('data-cms-options'));
        if (!is_array($items)) {
            $items = [];
        }
        $valueField = $select->getAttribute('data-cms-option-value') ?: 'name';
        $labelField = $select->getAttribute('data-cms-option-label') ?: $valueField;

        $first = null;
        if ($select->hasAttribute('data-cms-options-keep-first')) {
            $firstOption = $select->getElementsByTagName('option')->item(0);
            if ($firstOption instanceof DOMElement) {
                $first = $firstOption->cloneNode(true);
            }
        }
        while ($select->firstChild) {
            $select->removeChild($select->firstChild);
        }
        if ($first instanceof DOMElement) {
            $this->processNode($first, $content, $manifest, $base);
            foreach ($first->getElementsByTagName('*') as $node) {
                if ($node instanceof DOMElement) {
                    $this->processNode($node, $content, $manifest, $base);
                }
            }
            $select->appendChild($first);
        }
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $value = $this->textValue($item[$valueField] ?? '');
            $label = $this->textValue($item[$labelField] ?? $value);
            $option = $select->ownerDocument->createElement('option');
            $option->setAttribute('value', $value);
            $option->textContent = $label;
            $select->appendChild($option);
        }
    }

    private function resolveJsonLd(mixed $node, array $content): mixed
    {
        if (is_array($node)) {
            $out = [];
            foreach ($node as $key => $value) {
                $out[$key] = $this->resolveJsonLd($value, $content);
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
        $value = Templates::valueAt($content, $path);
        if ($type === 'number') {
            return is_numeric($value) ? (float)$value : 0;
        }
        if ($type === 'bool') {
            return (bool)$value;
        }
        return $value;
    }

    private function textValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '';
        }
        if (is_array($value)) {
            return '';
        }
        return (string)$value;
    }

    /** Tolak skema berbahaya pada href/src; izinkan URL relatif dan skema umum. */
    private function safeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('~^\s*(javascript|vbscript|data):~i', $url)) {
            return '';
        }
        // Media library disimpan relatif agar bisa dipakai dinamis maupun export.
        if (str_starts_with($url, 'uploads/')) {
            return Cms::mediaUrl($url);
        }
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $url)
            && !preg_match('~^(https?|mailto|tel|sms|wa):~i', $url)) {
            return '';
        }
        return $url;
    }

    /** Sanitasi rich text: tag aman, tanpa event handler atau URL javascript:. */
    public function sanitizeHtml(string $html): string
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

        $walk = function (DOMNode $node) use (&$walk, $allowed): void {
            if ($node instanceof DOMElement) {
                $tag = strtolower($node->tagName);
                if (!in_array($tag, $allowed, true)) {
                    if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed'], true)) {
                        $node->parentNode?->removeChild($node);
                        return;
                    }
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
}
