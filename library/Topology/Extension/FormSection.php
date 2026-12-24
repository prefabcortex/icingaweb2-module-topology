<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Extension;

use Closure;
use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Topology\Common\Form;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Hook\V1\GroupReading;
use Icinga\Module\Topology\Hook\V1\Section;
use Icinga\Module\Topology\Label\Metric;
use Icinga\Module\Topology\Plan\Value;
use InvalidArgumentException;
use ipl\Html\Contract\FormElement;
use ipl\Html\Html;
use ipl\I18n\Translation;
use ipl\Sql\Connection;
use ipl\Stdlib\Filter;
use ipl\Validator\CallbackValidator;
use ipl\Web\Url;
use Psr\Http\Message\UploadedFileInterface;

/**
 * The fields of one extension in a properties form. In the form they have the name of the module in front, so
 * two extensions can use the same names.
 */
final class FormSection implements Section
{
    use Translation;

    /** @var list<string> The names of its fields, as the extension gave them */
    private array $names = [];

    /** @var array<string, array{sent: ?Picture, stored: mixed}> What was uploaded and what was there, by field */
    private array $pictures = [];

    /** @var list<string> The fields of the pictures that are there */
    private array $removable = [];

    private bool $headed = false;

    public function __construct(
        private readonly Form $form,
        private readonly Objects $objects,
        private readonly string $module,
        private readonly string $label
    ) {
        $this->translationDomain = 'topology';
    }

    /**
     * @param array<string, mixed> $options
     */
    public function add(string $type, string $name, array $options = []): FormElement
    {
        if (preg_match('/^\w+$/', $name) !== 1 || in_array($name, $this->names, true)) {
            throw new InvalidArgumentException("The name \"$name\" is taken or is not made of letters, digits and _");
        }

        $this->heading();
        $this->names[] = $name;
        // A suggestion would be saved while it is typed
        $submit = $type === 'suggestion' ? ['data-auto-submit' => true] : ['class' => 'autosubmit'];
        $this->form->addElement($type, $this->field($name), [...$submit, ...$options]);

        return $this->form->getElement($this->field($name));
    }

    /**
     * @param array<string, mixed> $options
     */
    public function addValue(string $name, array $options = []): FormElement
    {
        return $this->addSearch(
            $name,
            ['placeholder' => $this->translate('Type to search, host!service!value'), ...$options],
            'value',
            ['single' => 1],
            $this->wrong(...)
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    public function addIcon(string $name, array $options = []): FormElement
    {
        return $this->add('suggestion', $name, $this->form->iconOptions($options));
    }

    /**
     * @param array<string, mixed> $options
     */
    public function addHost(string $name, array $options = []): FormElement
    {
        return $this->addSearch($name, $options, 'host', [], fn(string $value): ?string =>
            $this->objects->hosts()->filter(Filter::equal('name', $value))->first() instanceof Host
                ? null
                : $this->translate('There is no such host'));
    }

    /**
     * @param array<string, mixed> $options
     */
    public function addService(string $name, array $options = []): FormElement
    {
        return $this->addSearch(
            $name,
            ['placeholder' => $this->translate('Type to search, host!service'), ...$options],
            'service',
            [],
            function (string $name): ?string {
                $value = Value::parse($name);

                return $value?->label === null && $this->service($value) instanceof Service
                    ? null
                    : $this->translate('There is no such service');
            }
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    public function addHostGroup(string $name, array $options = []): FormElement
    {
        return $this->addGroup(Groups::HOSTS, $name, $options);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function addServiceGroup(string $name, array $options = []): FormElement
    {
        return $this->addGroup(Groups::SERVICES, $name, $options);
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $settings
     */
    public function addMeter(string $name, array $options = [], array $settings = []): void
    {
        $this->addValue($name, ['value' => $settings[$name] ?? null, ...$options]);
        $parts = [
            'min'      => $this->translate('Minimum'),
            'max'      => $this->translate('Maximum'),
            'warning'  => $this->translate('Warning from'),
            'critical' => $this->translate('Critical from')
        ];
        foreach ($parts as $part => $label) {
            $this->add('number', "{$name}_$part", [
                'label'       => $label,
                'step'        => 'any',
                'placeholder' => $this->translate('As the check says'),
                'value'       => $settings["{$name}_$part"] ?? null
            ]);
        }
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $settings
     *
     * @return ?array{id: string, width: int, height: int}
     */
    public function addPicture(string $name, array $options = [], array $settings = []): ?array
    {
        $file = $this->sent($name);
        $sent = $file instanceof UploadedFileInterface && $file->getError() === UPLOAD_ERR_OK
            ? Picture::read((string) $file->getStream())
            : null;
        $validators = $options['validators'] ?? [];
        $this->add('file', $name, [
            'label'       => $this->translate('Picture'),
            'description' => $this->translate('PNG, JPEG, WebP or SVG, 2 MB at most'),
            'accept'      => '.png,.jpg,.jpeg,.webp,.svg',
            ...$options,
            'validators'  => [
                new CallbackValidator(function (mixed $value, CallbackValidator $validator) use ($sent): bool {
                    if ($value === null || $sent instanceof Picture) {
                        return true;
                    }

                    $validator->addMessage(
                        $value instanceof UploadedFileInterface && $value->getError() === UPLOAD_ERR_INI_SIZE
                            ? $this->form->tooBig()
                            : $this->translate(
                                'It must be a PNG, JPEG, WebP or SVG with at most 2 MB and 10000 pixels a side'
                            )
                    );

                    return false;
                }),
                ...(is_array($validators) ? $validators : [])
            ]
        ]);
        $stored = $this->sent("{$name}_remove") === null ? $settings[$name] ?? null : null;
        $this->pictures[$name] = ['sent' => $sent, 'stored' => $stored];
        /** @var ?array{id: string, width: int, height: int} $picture */
        $picture = $sent?->stored() ?? $stored;
        if ($picture !== null) {
            $this->removable[] = $name;
        }

        return $picture;
    }

    /**
     * Once the extension has added its fields: a button for each picture to remove it, below all of them. It is not
     * an element of the form, which would then only save when a button is pressed.
     */
    public function finish(): void
    {
        if ($this->removable !== []) {
            // Enter presses the first button of a form. This one is not to be seen and only saves.
            $this->form->addHtml(Html::tag('input', ['type' => 'submit', 'class' => 'primary-submit-btn-duplicate']));
        }

        foreach ($this->removable as $name) {
            $button = $this->form->createElement('submit', $this->field("{$name}_remove"), [
                'label' => $this->translate('Remove the picture'),
                'class' => 'btn-remove'
            ]);
            $this->form->addHtml(Html::tag('div', ['class' => 'control-group form-controls'], $button));
        }
    }

    public function addHint(string $text): void
    {
        $this->heading();
        $this->form->addHtml(Html::tag('p', ['class' => 'hint'], $text));
    }

    public function value(string $name): mixed
    {
        return in_array($name, $this->names, true) ? $this->form->getElement($this->field($name))->getValue() : null;
    }

    public function sent(string $name): mixed
    {
        return $this->form->getPopulatedValue($this->field($name));
    }

    /**
     * Stores the pictures that were uploaded
     *
     * @return array<string, mixed> The values of its fields, by the names the extension gave them
     */
    public function save(Connection $db, int $planId): array
    {
        $values = array_combine($this->names, array_map($this->value(...), $this->names));
        foreach ($this->pictures as $name => ['sent' => $sent, 'stored' => $stored]) {
            $sent?->save($db, $planId);
            $values[$name] = $sent?->stored() ?? $stored;
        }

        return $values;
    }

    /**
     * @param Groups::HOSTS|Groups::SERVICES $kind
     * @param array<string, mixed> $options
     */
    private function addGroup(string $kind, string $name, array $options): FormElement
    {
        return $this->addSearch($name, $options, 'group', ['of' => $kind], fn(string $value): ?string =>
            (new Groups($this->objects))->get($kind, $value) instanceof GroupReading
                ? null
                : $this->translate('There is no such group'));
    }

    /**
     * A field that suggests what there is while the user types
     *
     * @param array<string, mixed> $options
     * @param string $action Of the SuggestController
     * @param array<string, string|int> $params For it
     * @param Closure(string): ?string $wrong What is wrong with a value, null if nothing
     */
    private function addSearch(
        string $name,
        array $options,
        string $action,
        array $params,
        Closure $wrong
    ): FormElement {
        $validators = $options['validators'] ?? [];

        return $this->add('suggestion', $name, [
            'placeholder'    => $this->translate('Type to search'),
            ...$options,
            'suggestionsUrl' => Url::fromPath(
                "topology/suggest/$action",
                [...$params, 'showCompact' => true, '_disableLayout' => 1]
            ),
            'validators'     => [
                new CallbackValidator(function (mixed $value, CallbackValidator $validator) use ($wrong): bool {
                    $message = is_string($value) && $value !== '' ? $wrong($value) : null;
                    if ($message !== null) {
                        $validator->addMessage($message);
                    }

                    return $message === null;
                }),
                ...(is_array($validators) ? $validators : [])
            ]
        ]);
    }

    private function field(string $name): string
    {
        return "{$this->module}_$name";
    }

    /**
     * Before the first of its fields
     */
    private function heading(): void
    {
        if ($this->names !== [] || $this->headed || $this->label === '') {
            return;
        }

        $this->headed = true;
        $this->form->addHtml(Html::tag('h3', ['class' => 'section'], $this->label));
    }

    /**
     * What is wrong with the name of a value, null if there is such a value of a service the user may see
     */
    private function wrong(string $name): ?string
    {
        $value = Value::parse($name);
        if (! $value instanceof Value || $value->label === null) {
            return $this->translate('Write it as host!service!value');
        }

        $service = $this->service($value);
        if (! $service instanceof Service) {
            return $this->translate('There is no such service');
        }

        $labels = array_map(fn(array $metric): string => $metric[0]->getLabel(), Metric::allOf($service));

        // Without performance data now, a value may come later
        return $labels !== [] && ! in_array($value->label, $labels, true)
            ? $this->translate('The service has no such value')
            : null;
    }

    /**
     * The service of a value, null if there is none or the user may not see it
     */
    private function service(?Value $value): ?Service
    {
        return $value instanceof Value
            ? $this->objects->services()->with(['state', 'host'])->filter(Filter::all(
                Filter::equal('host.name', $value->host),
                Filter::equal('name', $value->service)
            ))->first()
            : null;
    }
}
