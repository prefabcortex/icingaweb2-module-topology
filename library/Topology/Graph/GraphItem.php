<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Graph;

use Icinga\Module\Icingadb\Model\HostState;
use Icinga\Module\Icingadb\Model\State;
use Icinga\Module\Topology\Extension\Extensions;
use Icinga\Module\Topology\Hook\V1\Action;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Look;
use JsonSerializable;

/**
 * One item of the plan as Cytoscape element
 */
abstract class GraphItem implements JsonSerializable
{
    /** What Icinga adds to the severity of a problem nobody handles */
    private const UNHANDLED = 2048;

    protected ?string $classes = null;

    private readonly Look $look;

    /** @var list<array{name: string, value: string}> Below what it shows */
    private array $rows = [];

    /** @var list<array{text: string, color: string}> */
    private array $badges = [];

    /** @var list<array{name: string, value: string}> In its tooltip */
    private array $tips = [];

    /** @var list<Action> For its menu */
    private array $actions = [];

    /** @var ?array<string, mixed> What an element of a type of an extension shows */
    private ?array $content = null;

    /** @var ?array{state: string, handled: bool} The state an extension gave an element of its type */
    private ?array $shown = null;

    /** The page an extension lets a click on an element of its type open */
    private ?string $opens = null;

    /** @var list<array{name: string, confirm: ?string}> What a click on an element of a type of an extension does */
    private array $acts = [];

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(private readonly string $id, private readonly array $data)
    {
        $this->look = new Look();
    }

    /**
     * The name of a state. Icinga has none for a host that is down only because of what is before it.
     */
    public static function nameOf(State $state): string
    {
        return $state instanceof HostState && $state->getStateText() === 'down' && ! $state->is_reachable
            ? 'unreachable'
            : $state->getStateText();
    }

    /**
     * Its name in the plan, like "element:3"
     */
    public function key(): string
    {
        return $this->id;
    }

    /**
     * The state that colors it, like "up" or "critical"
     */
    public function stateText(): ?string
    {
        $state = $this->data['state'] ?? null;

        return is_string($state) ? $state : null;
    }

    public function isHandled(): bool
    {
        return ($this->data['handled'] ?? null) === true;
    }

    /**
     * Whether a click on it does something on the server
     */
    public function isButton(): bool
    {
        return $this->acts !== [];
    }

    /**
     * Takes what an extension adds to it. Of two that set the same look, the later one wins.
     *
     * @see Extensions::decorate()
     *
     * @param array{rows: list<array{name: string, value: string}>, badges: list<array{text: string, color: string}>,
     *     tips: list<array{name: string, value: string}>, actions: list<Action>, content: ?array<string, mixed>,
     *     shown?: ?array{state: string, handled: bool}, opens?: ?string,
     *     acts?: list<array{name: string, confirm: ?string}>} $added
     */
    public function add(Look $look, array $added): void
    {
        $this->look->with($look);
        $this->rows = [...$this->rows, ...$added['rows']];
        $this->badges = [...$this->badges, ...$added['badges']];
        $this->tips = [...$this->tips, ...$added['tips']];
        $this->actions = [...$this->actions, ...$added['actions']];
        $this->content = $added['content'] ?? $this->content;
        $this->shown = $added['shown'] ?? $this->shown;
        $this->opens = $added['opens'] ?? $this->opens;
        $this->acts = [...$this->acts, ...$added['acts'] ?? []];
    }

    /**
     * The states of its host, its service and those an extension gave it that are a problem nobody handles
     *
     * @return list<string>
     */
    public function problems(): array
    {
        return array_values(array_filter(
            [$this->data['problem'] ?? null, $this->shownProblem()],
            is_string(...)
        ));
    }

    /**
     * @return array{classes?: string, data: array<string, mixed>}
     */
    public function jsonSerialize(): array
    {
        $problems = $this->problems();
        // Cytoscape counts null as set
        $data = array_filter([
            ...$this->data,
            ...($this->shown === null ? [] : [
                'state'    => $this->shown['state'],
                // Like Icinga's: a problem nobody handles is worse than any handled one
                'severity' => Item::STATES[$this->shown['state']]
                    + ($this->shownProblem() === null ? 0 : self::UNHANDLED),
                'handled'  => $this->shown['handled'] ? true : null
            ]),
            ...($this->opens === null ? [] : ['url' => $this->opens]),
            // The rows of a connection without a label are its label
            'label'   => $this->data['label'] ?? ($this->rows === [] ? null : ['title' => '']),
            'look'    => $this->look->isEmpty() ? null : $this->look,
            'rows'    => $this->rows === [] ? null : $this->rows,
            'badges'  => $this->badges === [] ? null : $this->badges,
            'tips'    => $this->tips === [] ? null : $this->tips,
            'actions' => $this->actions === [] ? null : $this->actions,
            'acts'    => $this->acts === [] ? null : $this->acts,
            'problem'  => null,
            'problems' => $problems === [] ? null : $problems,
            // An object for the scripts, also if empty
            'content' => $this->content === null ? null : (object) $this->content
        ], fn($value): bool => $value !== null);
        $item = ['data' => ['id' => $this->id, ...$data]];
        if ($this->classes !== null) {
            $item['classes'] = $this->classes;
        }

        return $item;
    }

    /**
     * The state that colors it, with Icinga's severity to find the worst. A handled problem has a paler color.
     *
     * @return array{state: ?string, severity: ?int, handled: ?true}
     */
    protected static function state(?State $state): array
    {
        return [
            'state'    => $state?->getStateText(),
            'severity' => $state?->severity,
            'handled'  => $state instanceof State && $state->is_problem && $state->is_handled ? true : null
        ];
    }

    /**
     * The state of a host or service if it is a problem nobody handles, for the scripts of the extensions. Unlike the
     * state that colors it, it does not depend on the view.
     */
    protected static function problem(?State $state): ?string
    {
        return $state instanceof State && $state->severity >= self::UNHANDLED ? self::nameOf($state) : null;
    }

    private function shownProblem(): ?string
    {
        return $this->shown === null || $this->shown['handled'] || Item::STATES[$this->shown['state']] <= 16
            ? null
            : $this->shown['state'];
    }
}
