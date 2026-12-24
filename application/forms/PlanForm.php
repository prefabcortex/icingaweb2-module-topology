<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Forms;

use Icinga\Module\Topology\Access\Access;
use Icinga\Module\Topology\Common\Form;
use Icinga\Module\Topology\Model\Plan;
use Icinga\Module\Topology\Plan\Snapshot;
use Icinga\Web\Session;
use ipl\Sql\Connection;
use ipl\Stdlib\Filter;
use ipl\Validator\CallbackValidator;
use ipl\Web\Common\CsrfCounterMeasure;

/**
 * Creates a plan, copies one or renames it, its name is unique
 */
final class PlanForm extends Form
{
    use CsrfCounterMeasure;

    /**
     * @param ?int $id The plan to rename, without it a new one is created
     * @param ?int $copyOf The plan to copy into the new one
     */
    public function __construct(
        private readonly Connection $db,
        private ?int $id = null,
        private readonly ?int $copyOf = null
    ) {
    }

    public static function rename(Connection $db, Plan $plan): self
    {
        return (new self($db, $plan->id))->populate(['name' => $plan->name]);
    }

    public static function copy(Connection $db, Plan $plan): self
    {
        $form = new self($db, null, $plan->id);

        return $form->populate(['name' => sprintf($form->translate('%s (copy)'), $plan->name)]);
    }

    /**
     * The plan that was created or renamed, once the form was submitted
     */
    public function getId(): ?int
    {
        return $this->id;
    }

    protected function assemble(): void
    {
        $this->addNameElement('name', [
            'label'      => $this->translate('Name'),
            'required'   => true,
            // Renaming saves at once, the modal to create has a button
            'class'      => $this->id === null ? null : 'autosubmit',
            'validators' => [new CallbackValidator(function (mixed $value, CallbackValidator $validator): bool {
                $query = Plan::on($this->db)->filter(Filter::equal('name', $value));
                if ($this->id !== null) {
                    $query->filter(Filter::unequal('id', $this->id));
                }

                if ($query->execute()->hasResult()) {
                    $validator->addMessage($this->translate('There is a plan with this name already'));

                    return false;
                }

                // An access check in a form: the name decides who may edit a plan, and only the form knows the
                // new name. With another name, the user could not see the plan any more.
                if (! is_string($value) || ! Access::ofUser()->edits($value)) {
                    $validator->addMessage($this->translate('Your roles do not let you edit a plan with this name'));

                    return false;
                }

                return true;
            })]
        ]);
        if ($this->id === null) {
            $this->addElement('submit', 'submit', ['label' => $this->copyOf === null
                ? $this->translate('Create plan')
                : $this->translate('Copy plan')]);
        }

        $this->addCsrfCounterMeasure(Session::getSession()->getId());
    }

    protected function onSuccess(): void
    {
        if ($this->copyOf !== null) {
            $this->id = Snapshot::copy($this->db, $this->copyOf, $this->value('name'));
        } elseif ($this->id === null) {
            $this->db->insert('plan', ['name' => $this->value('name')]);
            $this->id = (int) $this->db->lastInsertId('plan_id_seq');
        } else {
            $this->db->update('plan', ['name' => $this->value('name')], ['id = ?' => $this->id]);
        }
    }
}
