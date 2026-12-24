<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Plan;

use Icinga\Module\Topology\Forms\ViewForm;
use Icinga\Module\Topology\Model\Plan as PlanModel;
use Icinga\Module\Topology\Tests\Plan\ViewTest;

/**
 * How a plan is shown: as saved, unless the parameters of the URL say otherwise
 *
 * @see ViewTest
 */
final readonly class View
{
    /** The parameters of the view, without them the plan is shown as saved */
    public const PARAMS = ['worst', 'focus', 'highlight', 'lines', 'direction', 'collapse'];

    /**
     * @param bool $worst Color hosts that are up by their worst service
     * @param bool $focus Fade what is fine
     * @param bool $highlight Fade everything but what the mouse is on
     * @param string $lines curved, straight or angular
     * @param string $direction right or down
     * @param list<int> $collapse The collapsed groups
     */
    public function __construct(
        public bool $worst,
        public bool $focus,
        public bool $highlight,
        public string $lines,
        public string $direction,
        public array $collapse
    ) {
    }

    public static function saved(PlanModel $plan): self
    {
        return new self(
            $plan->worst,
            $plan->focus,
            $plan->highlight,
            $plan->line_style,
            $plan->direction,
            self::ids($plan->collapse ?? '')
        );
    }

    /**
     * This view with what the URL has, a value it does not know is left out
     *
     * @param array<string, mixed> $params By the names in {@see PARAMS}, null if not in the URL
     */
    public function with(array $params): self
    {
        $collapse = $params['collapse'] ?? null;
        $choose = fn(string $param, array $values, string $default): string =>
            in_array($params[$param] ?? null, $values, true) ? $params[$param] : $default;

        return new self(
            (bool) ($params['worst'] ?? $this->worst),
            (bool) ($params['focus'] ?? $this->focus),
            (bool) ($params['highlight'] ?? $this->highlight),
            $choose('lines', ['curved', 'straight', 'angular'], $this->lines),
            $choose('direction', ['right', 'down'], $this->direction),
            is_string($collapse) ? self::ids($collapse) : $this->collapse
        );
    }

    /**
     * The view as parameters, as the form that saves it takes them, see ViewForm
     *
     * @see ViewForm
     *
     * @return array<string, int|string>
     */
    public function toParams(): array
    {
        return [
            'worst'     => (int) $this->worst,
            'focus'     => (int) $this->focus,
            'highlight' => (int) $this->highlight,
            'lines'     => $this->lines,
            'direction' => $this->direction,
            'collapse'  => implode(',', $this->collapse)
        ];
    }

    /**
     * @return list<int>
     */
    private static function ids(string $list): array
    {
        $ids = array_filter(explode(',', $list), fn(string $id): bool => $id !== '');

        return array_map(intval(...), array_values($ids));
    }
}
