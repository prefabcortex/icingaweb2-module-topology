<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

use Icinga\Module\Topology\Tests\Hook\LookTest;
use InvalidArgumentException;
use JsonSerializable;

/**
 * How an item of a plan looks, other than by its state. This list is all there is, the plan draws nothing else
 * for an extension. What is not set stays as it is.
 *
 * @see LookTest
 */
final class Look implements JsonSerializable
{
    private ?float $opacity = null;

    private ?Color $background = null;

    private ?LineStyle $line = null;

    private ?Color $lineColor = null;

    private ?int $lineWidth = null;

    private ?float $pulse = null;

    private ?float $flow = null;

    private bool $reverse = false;

    /**
     * How much of the item is seen, from 0 for nothing to 1 for all of it. What is in a group fades with it.
     * The plan multiplies it with its own fading of what the mouse is not on.
     */
    public function opacity(float $opacity): static
    {
        $this->opacity = $this->part($opacity);

        return $this;
    }

    /**
     * Tints the background of an element or group. A connection has none.
     */
    public function background(Color $color): static
    {
        $this->background = $color;

        return $this;
    }

    /**
     * The line of a connection, or the frame of an element or group
     */
    public function line(LineStyle $style): static
    {
        $this->line = $style;

        return $this;
    }

    /**
     * The color of the line of a connection, or of the frame of an element or group, instead of the one of its state
     */
    public function lineColor(Color $color): static
    {
        $this->lineColor = $color;

        return $this;
    }

    /**
     * How wide the line of a connection or the frame of an element or group is
     *
     * @param int $width From 1 to 8, the plan draws lines 3 wide and frames 2
     */
    public function lineWidth(int $width): static
    {
        $this->lineWidth = max(1, min(8, $width));

        return $this;
    }

    /**
     * The item fades out and in again and again, to catch the eye
     *
     * @param float $speed From 0 for slow to 1 for fast
     */
    public function pulse(float $speed = 0.5): static
    {
        $this->pulse = $this->part($speed);

        return $this;
    }

    /**
     * Dashes that move along a connection, from its start to its end. An element or group has none.
     *
     * @param float $speed From 0 for standing still to 1 for fast
     * @param bool $reverse From its end to its start
     */
    public function flow(float $speed, bool $reverse = false): static
    {
        $this->flow = $this->part($speed);
        $this->reverse = $reverse;

        return $this;
    }

    /**
     * Takes what the other look sets, so of two extensions the later one wins
     */
    public function with(self $other): static
    {
        $this->opacity = $other->opacity ?? $this->opacity;
        $this->background = $other->background ?? $this->background;
        $this->line = $other->line ?? $this->line;
        $this->lineColor = $other->lineColor ?? $this->lineColor;
        $this->lineWidth = $other->lineWidth ?? $this->lineWidth;
        $this->pulse = $other->pulse ?? $this->pulse;
        if ($other->flow !== null) {
            $this->flow = $other->flow;
            $this->reverse = $other->reverse;
        }

        return $this;
    }

    public function isEmpty(): bool
    {
        return $this->jsonSerialize() === [];
    }

    /**
     * @return array{opacity?: float, background?: string, line?: string, lineColor?: string, lineWidth?: int,
     *     pulse?: float, flow?: float, reverse?: true}
     */
    public function jsonSerialize(): array
    {
        return array_filter([
            'opacity'    => $this->opacity,
            'background' => $this->background?->value,
            'line'       => $this->line?->value,
            'lineColor'  => $this->lineColor?->value,
            'lineWidth'  => $this->lineWidth,
            'pulse'      => $this->pulse,
            'flow'       => $this->flow,
            'reverse'    => $this->flow !== null && $this->reverse ? true : null
        ], fn(mixed $value): bool => $value !== null);
    }

    /**
     * A number from 0 to 1, what is outside becomes the nearest of them
     */
    private function part(float $number): float
    {
        if (is_nan($number)) {
            throw new InvalidArgumentException('Not a number');
        }

        return max(0.0, min(1.0, $number));
    }
}
