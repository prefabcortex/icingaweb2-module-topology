<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

use Icinga\Module\Topology\Tests\Hook\ItemTest;
use InvalidArgumentException;
use ipl\Web\Url;

/**
 * A plan, element, group or connection as an extension sees it. In {@see ExtensionHook::decorate()} the extension
 * says what it adds to it.
 *
 * @see ItemTest
 */
final class Item
{
    /** How many rows, badges and rows of the tooltip one extension can add to an item, more would not fit */
    public const MAX_ROWS = 10;

    public const MAX_BADGES = 5;

    public const MAX_TIPS = 10;

    /** The states an extension can give its elements, with how bad they are, like Icinga's severity */
    public const STATES = [
        'up'          => 0,
        'ok'          => 0,
        'pending'     => 16,
        'warning'     => 32,
        'unknown'     => 64,
        'unreachable' => 64,
        'critical'    => 128,
        'down'        => 128
    ];

    private readonly Look $look;

    /** @var list<array{name: string, value: string}> */
    private array $rows = [];

    /** @var list<array{text: string, color: string}> */
    private array $badges = [];

    /** @var list<array{name: string, value: string}> */
    private array $tips = [];

    /** @var list<Action> */
    private array $actions = [];

    /** @var ?array<string, mixed> */
    private ?array $content = null;

    /** @var ?array{state: string, handled: bool} */
    private ?array $shown = null;

    private ?string $opens = null;

    /** @var array<string, array{name: string, confirm: ?string}> */
    private array $acts = [];

    /**
     * @param array<string, mixed> $settings What the extension has stored for it, see {@see ExtensionHook::settings()}
     * @param ?string $state The state that colors it, like "up", "critical" or "pending". None in the properties,
     * for a plan or group, and without a host or service the user may see.
     * @param ?string $host Of an element
     * @param ?string $service Of a connection, as "host!service"
     * @param ?string $type Of an element of an extension, like "topologygauges-dial", see {@see ElementType}
     */
    public function __construct(
        public readonly Kind $kind,
        public readonly int $id,
        public readonly string $label,
        public readonly array $settings = [],
        public readonly ?string $state = null,
        public readonly bool $handled = false,
        public readonly ?string $host = null,
        public readonly ?string $service = null,
        public readonly ?string $type = null
    ) {
        $this->look = new Look();
    }

    /**
     * How it looks. A plan has no looks.
     */
    public function look(): Look
    {
        return $this->look;
    }

    /**
     * Adds a row below what an element or the label of a connection shows, like "uptime  12 d"
     */
    public function row(string $name, string $value): static
    {
        if (count($this->rows) < self::MAX_ROWS) {
            $this->rows[] = ['name' => $name, 'value' => $value];
        }

        return $this;
    }

    /**
     * Adds a short text in a colored box at the top right of an element, or in the header of a group or its tile
     */
    public function badge(string $text, Color $color = Color::Gray): static
    {
        if (trim($text) !== '' && count($this->badges) < self::MAX_BADGES) {
            $this->badges[] = ['text' => mb_substr(trim($text), 0, 20), 'color' => $color->value];
        }

        return $this;
    }

    /**
     * Adds a row to the tooltip of an element, a connection or a collapsed group, like "Uptime  12 d". For what is too
     * much for the plan itself.
     */
    public function tip(string $name, string $value): static
    {
        if (count($this->tips) < self::MAX_TIPS) {
            $this->tips[] = ['name' => mb_substr($name, 0, 200), 'value' => mb_substr($value, 0, 200)];
        }

        return $this;
    }

    /**
     * Adds an entry to its menu of the right mouse button, see {@see Action}. Those of the plan are in the menu
     * of the empty room around the elements.
     */
    public function action(string $label, Url|string $url, ?string $icon = null): static
    {
        $this->actions[] = new Action($label, $url, $icon);

        return $this;
    }

    /**
     * What an element of a type of the extension shows, or what the scripts of the extension need to know of the plan.
     * They get it as it is, see doc/04-Extending.md. Ignored for anything else.
     *
     * @param array<string, mixed> $content Must fit into JSON
     */
    public function content(array $content): static
    {
        if (json_encode($content) === false) {
            throw new InvalidArgumentException('The content does not fit into JSON');
        }

        $this->content = $content;

        return $this;
    }

    /**
     * The state of an element of a type of the extension: it colors its frame, and the plan counts it as a problem
     * or not. Ignored for anything else, a normal element has the state of its host.
     *
     * @param string $state One of {@see STATES}, like "ok", "warning" or "down"
     * @param bool $handled Whether someone takes care of the problem, the color is paler then
     */
    public function shows(string $state, bool $handled = false): static
    {
        if (! isset(self::STATES[$state])) {
            throw new InvalidArgumentException("\"$state\" is no state");
        }

        $this->shown = ['state' => $state, 'handled' => $handled && self::STATES[$state] > self::STATES['pending']];

        return $this;
    }

    /**
     * The page of Icinga Web a click on an element of a type of the extension opens beside the plan, like the
     * host of a normal element. Ignored for anything else.
     */
    public function opens(Url $url): static
    {
        $this->opens = $url->getAbsoluteUrl();

        return $this;
    }

    /**
     * What a click on an element of a type of the extension does, see {@see ExtensionHook::act()}. Offer only what the
     * user may do now: this is asked again at the click, and what is not offered then is refused. Without this the
     * element is no button. Ignored for anything else.
     *
     * @param string $name Lower case letters and digits. With several, the script says where each is.
     * @param ?string $confirm A question the user has to answer first. Say what happens: the label is only what someone
     *     wrote on the plan.
     */
    public function acts(string $name, ?string $confirm = null): static
    {
        if (preg_match('/^[a-z0-9]{1,30}$/', $name) !== 1) {
            throw new InvalidArgumentException("\"$name\" is not made of lower case letters and digits");
        }

        $this->acts[$name] = ['name' => $name, 'confirm' => $confirm];

        return $this;
    }

    /**
     * Its name in the plan, like "element:3"
     */
    public function key(): string
    {
        return "{$this->kind->value}:$this->id";
    }

    /**
     * What the extension added, for the module to draw
     *
     * @internal
     *
     * @return array{rows: list<array{name: string, value: string}>, badges: list<array{text: string, color: string}>,
     *     tips: list<array{name: string, value: string}>, actions: list<Action>, content: ?array<string, mixed>,
     *     shown: ?array{state: string, handled: bool}, opens: ?string,
     *     acts: list<array{name: string, confirm: ?string}>}
     */
    public function added(): array
    {
        return [
            'rows'    => $this->rows,
            'badges'  => $this->badges,
            'tips'    => $this->tips,
            'actions' => $this->actions,
            'content' => $this->content,
            'shown'   => $this->shown,
            'opens'   => $this->opens,
            'acts'    => array_values($this->acts)
        ];
    }
}
