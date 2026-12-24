<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Common;

use Icinga\Module\Topology\Tests\Common\FormTest;
use ipl\Html\FormElement\FileElement;
use ipl\Validator\CallbackValidator;
use ipl\Validator\StringLengthValidator;
use ipl\Web\Compat\CompatForm;
use ipl\Web\Url;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Icinga sets the translation domain for controllers only, forms would look in "icinga"
 *
 * @see FormTest
 */
abstract class Form extends CompatForm
{
    /** The most bytes the positions of a view may have, far more than a big plan needs */
    private const MAX_POSITIONS = 1_000_000;

    protected ?string $translationDomain = 'topology';

    public function handleRequest(ServerRequestInterface $request): static
    {
        parent::handleRequest($request);
        if ($this->isDropped()) {
            $this->addMessage($this->tooBig());
            $this->onError();
        }

        return $this;
    }

    /**
     * A form that PHP dropped is shown as if it was not sent, with a message
     */
    public function hasBeenSent(): bool
    {
        return parent::hasBeenSent() && ! $this->isDropped();
    }

    /**
     * The message for a file that is too big for the server
     */
    public function tooBig(): string
    {
        $limit = (new FileElement('file'))->getDefaultMaxFileSize();

        return sprintf(
            $this->translate('The file is too big, the server takes %s MB at most'),
            round($limit / 1024 ** 2, 1)
        );
    }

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

    /**
     * Whether it was bigger than post_max_size, PHP drops all of it then
     */
    private function isDropped(): bool
    {
        $request = $this->getRequest();
        $length = $request?->getServerParams()['CONTENT_LENGTH'] ?? null;

        return $request?->getMethod() === 'POST' && $request->getParsedBody() === []
            && is_numeric($length) && $length > ini_parse_quantity((string) ini_get('post_max_size'));
    }
}
