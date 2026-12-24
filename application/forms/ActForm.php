<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Forms;

use Icinga\Module\Topology\Common\Form;
use Icinga\Web\Session;
use ipl\Validator\CallbackValidator;
use ipl\Web\Common\CsrfCounterMeasure;

/**
 * Which element was clicked and what it does, sent by act.js. It says nothing else: the server looks up the rest.
 */
final class ActForm extends Form
{
    use CsrfCounterMeasure;

    /** @var array<string, mixed> */
    protected $defaultAttributes = ['class' => 'topology-act', 'hidden' => true];

    public function elementId(): int
    {
        return (int) $this->value('element');
    }

    public function actionName(): string
    {
        return $this->value('action');
    }

    protected function assemble(): void
    {
        $this->addElement('hidden', 'element', [
            'required'   => true,
            'validators' => [new CallbackValidator(
                fn(mixed $value): bool => filter_var($value, FILTER_VALIDATE_INT) !== false
            )]
        ]);
        $this->addElement('hidden', 'action', [
            'required'   => true,
            'validators' => [new CallbackValidator(fn(mixed $value): bool => is_string($value))]
        ]);
        $this->addCsrfCounterMeasure(Session::getSession()->getId());
    }
}
