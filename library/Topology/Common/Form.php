<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Common;

use ipl\Validator\StringLengthValidator;
use ipl\Web\Compat\CompatForm;

/**
 * Icinga sets the translation domain for controllers only, forms would look in "icinga"
 */
abstract class Form extends CompatForm
{
    protected ?string $translationDomain = 'topology';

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
