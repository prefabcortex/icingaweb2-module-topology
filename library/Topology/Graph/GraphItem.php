<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Graph;

use Icinga\Module\Icingadb\Model\HostState;
use Icinga\Module\Icingadb\Model\State;
use JsonSerializable;

/**
 * One item of the plan as Cytoscape element
 */
abstract class GraphItem implements JsonSerializable
{
    protected ?string $classes = null;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(private readonly string $id, private readonly array $data)
    {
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
     * @return array{classes?: string, data: array<string, mixed>}
     */
    public function jsonSerialize(): array
    {
        // Cytoscape counts null as set
        $item = ['data' => ['id' => $this->id, ...array_filter($this->data, fn($value): bool => $value !== null)]];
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
}
