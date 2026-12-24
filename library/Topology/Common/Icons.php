<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Common;

use Icinga\Application\Icinga;

/**
 * The solid Font Awesome icons of the Icinga PHP library
 */
final class Icons
{
    /**
     * The search terms by icon name, empty if the library has no metadata
     *
     * @return array<array-key, list<string>>
     */
    public static function all(): array
    {
        $library = Icinga::app()->getLibraries()->get('icinga-php-library');
        $file = $library?->getPath() . '/vendor/fortawesome/font-awesome/metadata/icons.json';
        $content = $library === null || ! is_readable($file) ? false : file_get_contents($file);

        return $content === false ? [] : self::fromMetadata($content);
    }

    /**
     * @return array<array-key, list<string>>
     */
    public static function fromMetadata(string $json): array
    {
        $icons = [];
        // PHP turns names like 500px or 0 into integer keys
        foreach ((array) json_decode($json, true, flags: JSON_THROW_ON_ERROR) as $name => $icon) {
            if (! is_array($icon) || ! in_array('solid', (array) ($icon['styles'] ?? []), true)) {
                continue;
            }

            $search = $icon['search'] ?? [];
            $terms = is_array($search) ? $search['terms'] ?? [] : [];
            $icons[$name] = array_values(array_filter((array) $terms, is_string(...)));
        }

        return $icons;
    }
}
