<?php
/**
 * src/helpers.php — helper global yang dipakai admin & situs publik.
 */
declare(strict_types=1);

if (!function_exists('h')) {
    function h(mixed $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
