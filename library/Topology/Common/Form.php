<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Common;

use ipl\Validator\CallbackValidator;
use ipl\Validator\StringLengthValidator;
use ipl\Web\Compat\CompatForm;

/**
 * Icinga sets the translation domain for controllers only, forms would look in "icinga"
 */
abstract class Form extends CompatForm
{
    /** The most bytes the positions of a view may have, far more than a big plan needs */
    private const MAX_POSITIONS = 1_000_000;

    protected ?string $translationDomain = 'topology';

    /**
     * For the name of a view: its direction, then its collapsed groups, like "right:group:3"
     */
    protected static function viewValidator(): CallbackValidator
    {
        return new CallbackValidator(fn(mixed $value): bool => is_string($value)
            && preg_match('/^[a-z]{1,20}(:group:\d{1,10})*$/', $value) === 1 && strlen($value) <= 255);
    }

    /**
     * For the positions of a view as JSON. Empty is fine, a field that needs them is required.
     */
    protected static function positionsValidator(): CallbackValidator
    {
        return new CallbackValidator(fn(mixed $value): bool => ! is_string($value) || $value === ''
            || (strlen($value) <= self::MAX_POSITIONS && is_array(json_decode($value, true))));
    }

    /**
     * A text field for a name or label, no longer than its column
     *
     * @param array<string, mixed> $options
     */
    protected function addNameElement(string $name, array $options): void
    {
        $validators = $options['validators'] ?? [];
        $this->addElement('text', $name, [
            'maxlength' => 255,
            ...$options,
            'validators' => [new StringLengthValidator(['max' => 255]), ...(is_array($validators) ? $validators : [])]
        ]);
    }

    /**
     * The value of a field without the spaces around it
     */
    protected function value(string $name): string
    {
        $value = $this->getValue($name);

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
