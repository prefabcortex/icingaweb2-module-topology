<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Extension;

use DOMDocument;
use Icinga\Module\Topology\Access\Access;
use Icinga\Module\Topology\Tests\Extension\PictureTest;
use ipl\Sql\Connection;

/**
 * A picture the user uploads in a field of an extension, see Section::addPicture(). It is stored once for each
 * plan, by the hash of its content. The settings, the snapshots and the steps of undo have only this id.
 *
 * @phpstan-type Stored array{id: string, width: int, height: int}
 *
 * @see PictureTest
 */
final readonly class Picture
{
    /** In bytes, what PHP lets a user upload by default */
    public const MAX_SIZE = 2 * 1024 * 1024;

    /** The most pixels of a side. A small file can have a lot of them, and each browser has to hold them all. */
    private const MAX_SIDE = 10000;

    private const TYPES = ['image/png', 'image/jpeg', 'image/webp'];

    private const SVG = 'image/svg+xml';

    private function __construct(
        public string $type,
        public string $content,
        public int $width,
        public int $height
    ) {
    }

    /**
     * The picture in a file, null if it is none the plans can show. What it is says only the content.
     */
    public static function read(string $content): ?self
    {
        if (strlen($content) > self::MAX_SIZE) {
            return null;
        }

        // It warns about files it does not know
        $size = @getimagesizefromstring($content);
        if ($size !== false && in_array($size['mime'], self::TYPES, true)) {
            // Browsers turn a photo as its camera says
            $turned = $size['mime'] === 'image/jpeg' && self::isTurned($content);
            $picture = new self($size['mime'], $content, $size[$turned ? 1 : 0], $size[$turned ? 0 : 1]);
        } else {
            $picture = self::svg($content);
        }

        return $picture instanceof self
            && min($picture->width, $picture->height) > 0
            && max($picture->width, $picture->height) <= self::MAX_SIDE ? $picture : null;
    }

    /**
     * A stored picture, null if there is none or it is of no plan the user may see
     *
     * @return ?array{type: string, content: string}
     */
    public static function ofVisiblePlan(Connection $db, Access $access, string $id): ?array
    {
        /** @var array<int, string> $plans */
        $plans = $db->fetchPairs(
            'SELECT p.id, p.name FROM picture i JOIN plan p ON p.id = i.plan_id WHERE i.id = ?',
            [$id]
        );
        $plan = array_key_first(array_filter($plans, $access->sees(...)));
        if ($plan === null) {
            return null;
        }

        /** @var array{type: string, content: string} $row */
        $row = (array) $db->fetchRow('SELECT type, content FROM picture WHERE plan_id = ? AND id = ?', [$plan, $id]);

        return [...$row, 'content' => (string) base64_decode($row['content'], true)];
    }

    /**
     * Copies the pictures of a plan to its copy, without those only its snapshots have
     */
    public static function copy(Connection $db, int $planId, int $newId): void
    {
        $db->prepexec(
            'INSERT INTO picture (plan_id, id, type, content)'
            . ' SELECT ?, id, type, content FROM picture WHERE plan_id = ?',
            [$newId, $planId]
        );
        self::clean($db, $newId);
    }

    /**
     * Stores it for a plan, and drops the pictures of the plan that nothing needs anymore
     */
    public function save(Connection $db, int $planId): void
    {
        self::clean($db, $planId);
        $id = $this->stored()['id'];
        $db->delete('picture', ['plan_id = ?' => $planId, 'id = ?' => $id]);
        $db->insert('picture', [
            'plan_id' => $planId,
            'id'      => $id,
            'type'    => $this->type,
            // MySQL and PostgreSQL take binary data in different ways, text in the same
            'content' => base64_encode($this->content)
        ]);
    }

    /**
     * What the settings of an extension have of it
     *
     * @return Stored
     */
    public function stored(): array
    {
        return ['id' => hash('sha256', $this->content), 'width' => $this->width, 'height' => $this->height];
    }

    /**
     * Drops the pictures that are not in the settings, the snapshots and the steps of undo. The id is a hash, so it is
     * in no text by chance.
     */
    private static function clean(Connection $db, int $planId): void
    {
        $db->prepexec(
            "DELETE FROM picture WHERE plan_id = ?"
            . " AND NOT EXISTS (SELECT 1 FROM extension_setting e WHERE e.settings LIKE CONCAT('%', picture.id, '%'))"
            . " AND NOT EXISTS (SELECT 1 FROM snapshot s"
            . " WHERE s.plan_id = picture.plan_id AND s.content LIKE CONCAT('%', picture.id, '%'))"
            . " AND NOT EXISTS (SELECT 1 FROM undo_step u"
            . " WHERE u.plan_id = picture.plan_id AND u.content LIKE CONCAT('%', picture.id, '%'))",
            [$planId]
        );
    }

    /**
     * An SVG gets its size in pixels, without it not every browser can draw it into a canvas. What else is in it does
     * not matter: it is never opened as a page, see PictureController, and an image runs and loads nothing.
     */
    private static function svg(string $content): ?self
    {
        $svg = new DOMDocument();
        $before = libxml_use_internal_errors(true);
        $loaded = $content !== '' && $svg->loadXML($content, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $root = $svg->documentElement;
        if (! $loaded || $root?->localName !== 'svg' || $root->namespaceURI !== 'http://www.w3.org/2000/svg') {
            return null;
        }

        $box = sscanf(strtr($root->getAttribute('viewBox'), ',', ' '), '%f %f %f %f');
        [$width, $height] = isset($box[3])
            ? [$box[2], $box[3]]
            : [rtrim($root->getAttribute('width'), 'px'), rtrim($root->getAttribute('height'), 'px')];
        [$width, $height] = [(int) ceil((float) $width), (int) ceil((float) $height)];
        $root->setAttribute('width', (string) $width);
        $root->setAttribute('height', (string) $height);

        return new self(self::SVG, (string) $svg->saveXML(), $width, $height);
    }

    /**
     * Whether a photo was taken with the camera on its side
     */
    private static function isTurned(string $content): bool
    {
        if (! function_exists('exif_read_data')) {
            return false;
        }

        $file = fopen('php://memory', 'w+b');
        if ($file === false) {
            return false;
        }

        fwrite($file, $content);
        // It warns about photos with broken data
        $exif = @exif_read_data($file);

        return is_array($exif) && in_array($exif['Orientation'] ?? 1, [5, 6, 7, 8], true);
    }
}
