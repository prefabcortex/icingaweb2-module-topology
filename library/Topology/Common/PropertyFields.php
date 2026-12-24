<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Common;

use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Topology\Label\Metric;
use Icinga\Module\Topology\Model\ShownValue;
use Icinga\Module\Topology\Plan\Trend;
use Icinga\Module\Topology\Plan\Value;
use ipl\Html\Html;
use ipl\Orm\Query;
use ipl\Sql\Connection;
use ipl\Stdlib\Filter;
use ipl\Validator\CallbackValidator;
use ipl\Web\FormElement\TermInput;
use ipl\Web\FormElement\TermInput\ValidatedTerm;
use ipl\Web\Url;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The fields the property forms of an element, connection and group have in common
 */
trait PropertyFields
{
    /** The field of each place of shown values */
    private const FIELDS = [Value::INFO => 'info', Value::TABLE => 'values', Value::TREND => 'trend_values'];

    /**
     * ipl takes a term input with a removed term for invalid, its terms are all it needs to save
     */
    public function handleRequest(ServerRequestInterface $request): static
    {
        $body = $request->getParsedBody();
        if (is_array($body)) {
            foreach ($body as $name => $field) {
                $data = is_array($field) && is_string($field['data'] ?? null)
                    ? json_decode($field['data'], true)
                    : null;
                if (! is_array($field) || ! is_array($data) || ($data['type'] ?? null) !== 'remove') {
                    continue;
                }

                unset($field['data']);
                $body[$name] = $field;
            }

            $request = $request->withParsedBody($body);
        }

        return parent::handleRequest($request);
    }

    protected function addIconElement(): void
    {
        $this->addElement('suggestion', 'icon', $this->iconOptions());
    }

    /**
     * A field for performance data: "host!service" for all values of a service, "host!service!value" for one.
     * It suggests what there is, the services of the host first. A description would go above the field, the label
     * has to say it all.
     *
     * @param Query<Service> $services The services the user may see
     * @param ?int $max How many values it takes, all if null
     */
    protected function addValuesElement(
        string $name,
        string $label,
        Query $services,
        ?string $host,
        ?int $max = null
    ): void {
        $validate = fn(array $terms) => $this->validateValues(
            array_filter($terms, fn(mixed $term): bool => $term instanceof ValidatedTerm),
            $services,
            $max
        );
        $input = (new TermInput($name, ['label' => $label]))
            ->setOrdered()
            ->setSuggestionUrl(Url::fromPath(
                'topology/suggest/value',
                ['host' => $host ?? '', 'showCompact' => true, '_disableLayout' => 1]
            ))
            ->on(TermInput::ON_ENRICH, $validate)
            ->on(TermInput::ON_ADD, $validate)
            ->on(TermInput::ON_SAVE, $validate)
            ->on(TermInput::ON_PASTE, $validate);
        $this->addElement($input);
        // Icinga's term input saves an added term, but not a removed one. Its own placeholder is too long for the
        // properties.
        $input->ensureAssembled()->getElement('value')->getAttributes()
            ->set('data-no-auto-submit-on-remove', false)
            ->set('placeholder', $this->translate('Type to search, host!service'));
    }

    /**
     * @param Query<Service> $services The services the user may see
     */
    protected function addTrendElements(Query $services, ?string $host): void
    {
        $this->addSection($this->translate('Trend'));
        // A duration saved before stays a choice
        $stored = $this->getPopulatedValue('trend');
        $durations = ['15m', '30m', '1h', '6h', '1d'];
        if (Trend::isDuration($stored) && ! in_array($stored, $durations, true)) {
            $durations[] = $stored;
        }

        $this->addElement('select', 'trend', [
            'label'       => $this->translate('Period'),
            'class'       => 'autosubmit',
            'description' => $this->translate('How far back the trend goes'),
            'options'     => ['' => $this->translate('None')] + array_combine($durations, $durations)
        ]);
        // Without a trend its fields only confuse, choosing one saves and loads the form again with them
        if (! Trend::isDuration($stored)) {
            return;
        }

        $this->addValuesElement('trend_values', $this->translate('Values'), $services, $host);
        $this->addElement('number', 'trend_max', [
            'label'       => $this->translate('Maximum'),
            'description' => $this->translate('The top of the scale, empty for the maximum of the performance data'),
            'step'        => 'any',
            'class'       => 'autosubmit',
            'validators'  => [new CallbackValidator(function (mixed $value, CallbackValidator $validator): bool {
                if (! is_scalar($value) || $value === '' || (is_numeric($value) && (float) $value > 0)) {
                    return true;
                }

                $validator->addMessage($this->translate('The maximum must be greater than zero'));

                return false;
            })]
        ]);
    }

    /**
     * A heading for the fields that follow
     */
    protected function addSection(string $title): void
    {
        $this->addHtml(Html::tag('h3', ['class' => 'section'], $title));
    }

    /**
     * @return array{trend: ?string, trend_max: ?float}
     */
    protected function trendColumns(): array
    {
        $max = $this->value('trend_max');

        return [
            'trend'     => $this->nullable('trend'),
            'trend_max' => is_numeric($max) && (float) $max > 0 ? (float) $max : null
        ];
    }

    /**
     * Replaces the shown values of an element or connection with those of the form
     *
     * @param string $owner element_id or connection_id
     */
    protected function saveValues(Connection $db, string $owner, int $id): void
    {
        $db->delete('shown_value', ["$owner = ?" => $id]);
        foreach (self::FIELDS as $place => $field) {
            $input = $this->hasElement($field) ? $this->getElement($field) : null;
            foreach ($input instanceof TermInput ? $input->getTerms() : [] as $term) {
                $value = Value::parse($term->getSearchValue());
                if (! ($value instanceof Value)) {
                    continue;
                }

                $db->insert('shown_value', [
                    $owner    => $id,
                    'place'   => $place,
                    'host'    => $value->host,
                    'service' => $value->service,
                    'label'   => $value->label
                ]);
            }
        }
    }

    /**
     * The values an element or connection shows, by field, to populate the form
     *
     * @param string $owner element_id or connection_id
     *
     * @return array<string, string>
     */
    private static function storedValues(Connection $db, string $owner, int $id): array
    {
        $terms = [];
        foreach (ShownValue::on($db)->filter(Filter::equal($owner, $id))->orderBy('id') as $row) {
            // As the term input reads it: separated by commas, each encoded
            $terms[self::FIELDS[$row->place] ?? $row->place][] = rawurlencode(
                (string) new Value($row->host, $row->service, $row->label)
            );
        }

        return array_map(fn(array $field): string => implode(',', $field), $terms);
    }

    /**
     * Mark the term as wrong
     *
     * ipl escapes the pattern with preg_quote(), but the browser refuses its \! and \- and then shows nothing
     */
    private static function reject(ValidatedTerm $term, string $message): void
    {
        $value = $term->getLabel() ?? $term->getSearchValue();
        $term->setMessage($message)->setPattern(
            sprintf(ValidatedTerm::DEFAULT_PATTERN, preg_replace('~[\\\\^$.*+?()[\]{}|/]~', '\\\\$0', $value))
        );
    }

    /**
     * Marks what is no "host!service" or "host!service!value" of a service the user may see, and what is too many
     *
     * @param array<ValidatedTerm> $terms The changed ones, by their place in the field
     * @param Query<Service> $services
     */
    private function validateValues(array $terms, Query $services, ?int $max): void
    {
        foreach ($terms as $i => $term) {
            if ($max === null || $i < $max) {
                continue;
            }

            self::reject($term, sprintf($this->translate('Choose at most %d values'), $max));
            unset($terms[$i]);
        }

        $values = [];
        $filter = Filter::any();
        foreach ($terms as $i => $term) {
            $value = Value::parse($term->getSearchValue());
            if (! $value instanceof Value) {
                self::reject($term, $this->translate('Write it as host!service or host!service!value'));

                continue;
            }

            $values[$i] = $value;
            $filter->add(Filter::all(Filter::equal('host.name', $value->host), Filter::equal('name', $value->service)));
        }

        // The labels of each service found
        $found = [];
        foreach ($values === [] ? [] : (clone $services)->with(['state', 'host'])->filter($filter) as $row) {
            /** @var Host $host */
            $host = $row->host;
            $found["$host->name!$row->name"] = array_map(
                fn(array $metric): string => $metric[0]->getLabel(),
                Metric::allOf($row)
            );
        }

        foreach ($values as $i => $value) {
            $labels = $found[$value->service()] ?? null;
            if ($labels === null) {
                self::reject($terms[$i], $this->translate('There is no such service'));
            } elseif ($value->label !== null && $labels !== [] && ! in_array($value->label, $labels, true)) {
                // Without performance data now, a value may come later
                self::reject($terms[$i], $this->translate('The service has no such value'));
            }
        }
    }
}
