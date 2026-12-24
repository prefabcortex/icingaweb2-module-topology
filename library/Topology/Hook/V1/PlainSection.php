<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

use ipl\Html\Contract\FormElement;
use ipl\Html\Form;

/**
 * A section in a plain form, for the tests of an extension: the fields that search are text fields, nothing is
 * looked up
 */
final class PlainSection implements Section
{
    private readonly Form $form;

    /** @var list<string> */
    private array $hints = [];

    /** @var array<string, ?array{id: string, width: int, height: int}> */
    private array $pictures = [];

    /**
     * @param array<string, mixed> $sent What the form is sent with
     */
    public function __construct(array $sent = [])
    {
        $this->form = new Form();
        $this->form->populate($sent);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function add(string $type, string $name, array $options = []): FormElement
    {
        $this->form->addElement($type, $name, $options);

        return $this->form->getElement($name);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function addValue(string $name, array $options = []): FormElement
    {
        return $this->add('text', $name, $options);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function addIcon(string $name, array $options = []): FormElement
    {
        return $this->add('text', $name, $options);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function addHost(string $name, array $options = []): FormElement
    {
        return $this->add('text', $name, $options);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function addService(string $name, array $options = []): FormElement
    {
        return $this->add('text', $name, $options);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function addHostGroup(string $name, array $options = []): FormElement
    {
        return $this->add('text', $name, $options);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function addServiceGroup(string $name, array $options = []): FormElement
    {
        return $this->add('text', $name, $options);
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $settings
     */
    public function addMeter(string $name, array $options = [], array $settings = []): void
    {
        $this->addValue($name, ['value' => $settings[$name] ?? null, ...$options]);
        foreach (['min', 'max', 'warning', 'critical'] as $part) {
            $this->add('number', "{$name}_$part", ['step' => 'any', 'value' => $settings["{$name}_$part"] ?? null]);
        }
    }

    /**
     * Nothing is uploaded, it is sent as it would be stored
     *
     * @param array<string, mixed> $options
     * @param array<string, mixed> $settings
     *
     * @return ?array{id: string, width: int, height: int}
     */
    public function addPicture(string $name, array $options = [], array $settings = []): ?array
    {
        /** @var ?array{id: string, width: int, height: int} $picture */
        $picture = $this->sent($name) ?? $settings[$name] ?? null;
        $this->pictures[$name] = $picture;

        return $picture;
    }

    public function addHint(string $text): void
    {
        $this->hints[] = $text;
    }

    public function value(string $name): mixed
    {
        return $this->form->hasElement($name) ? $this->form->getElement($name)->getValue() : null;
    }

    public function sent(string $name): mixed
    {
        return $this->form->getPopulatedValue($name);
    }

    /**
     * @return list<string> The hints that were added
     */
    public function hints(): array
    {
        return $this->hints;
    }

    /**
     * @return list<string> The names of the fields, in their order
     */
    public function names(): array
    {
        return array_map(strval(...), array_keys([...$this->pictures, ...$this->form->getElements()]));
    }

    /**
     * @return array<string, mixed> What the fields hold, by their names: what {@see ExtensionHook::settings()} gets
     */
    public function values(): array
    {
        $this->form->ensureAssembled();

        return [...$this->pictures, ...$this->form->getValues()];
    }

    /**
     * @return list<string> The messages of the fields that do not hold what their validators want
     */
    public function errors(): array
    {
        $errors = [];
        foreach ($this->form->getElements() as $element) {
            if ($element->isValid()) {
                continue;
            }

            $errors = [...$errors, ...array_values(array_filter($element->getMessages(), is_string(...)))];
        }

        return $errors;
    }
}
