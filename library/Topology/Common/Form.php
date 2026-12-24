<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Common;

use ipl\Validator\CallbackValidator;
use ipl\Validator\StringLengthValidator;
use ipl\Web\Compat\CompatForm;
use ipl\Web\Url;

/**
 * Icinga sets the translation domain for controllers only, forms would look in "icinga"
 */
abstract class Form extends CompatForm
{
    /** The most bytes the positions of a view may have, far more than a big plan needs */
    private const MAX_POSITIONS = 1_000_000;

    protected ?string $translationDomain = 'topology';

    /**
     * The options of a "suggestion" field for an icon, properties.js shows a preview in it
     *
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    public function iconOptions(array $options = []): array
    {
        $validators = $options['validators'] ?? [];

        return [
            'label'              => $this->translate('Icon'),
            'description'        => $this->translate('The name of a Font Awesome icon, type to search, like server'),
            'placeholder'        => $this->translate('Type to search'),
            'data-auto-submit'   => true,
            'data-topology-icon' => true,
            ...$options,
            'suggestionsUrl'     => Url::fromPath(
                'topology/suggest/icon',
                ['showCompact' => true, '_disableLayout' => 1]
            ),
            'validators'         => [
                new CallbackValidator(function (mixed $value, CallbackValidator $validator): bool {
                    $icons = Icons::all();
                    // Without metadata any name is fine
                    if (! is_string($value) || $value === '' || $icons === [] || isset($icons[$value])) {
                        return true;
                    }

                    $validator->addMessage($this->translate('There is no such icon'));

                    return false;
                }),
                ...(is_array($validators) ? $validators : [])
            ]
        ];
    }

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

    /**
     * Null for an empty field
     */
    protected function nullable(string $name): ?string
    {
        $value = $this->value($name);

        return $value === '' ? null : $value;
    }

    /**
     * The edit session that topology.js sends with a hidden form, for {@see Snapshot::before()}
     */
    protected function session(): ?string
    {
        $sent = $this->getRequest()?->getParsedBody();
        $session = is_array($sent) ? $sent['session'] ?? null : null;

        return is_string($session) ? $session : null;
    }
}
