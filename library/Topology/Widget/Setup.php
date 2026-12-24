<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Widget;

use ipl\Html\BaseHtmlElement;
use ipl\Html\Html;
use ipl\I18n\Translation;
use ipl\Web\Url;
use ipl\Web\Widget\Link;

/**
 * The steps to set up the database
 */
final class Setup extends BaseHtmlElement
{
    use Translation;

    private const CREATE_DATABASE = <<<'SQL'
        CREATE DATABASE topology CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
        CREATE USER 'topology'@'localhost' IDENTIFIED BY 'secret';
        GRANT ALL ON topology.* TO 'topology'@'localhost';
        SQL;

    /** @var array<string, mixed> */
    protected $defaultAttributes = ['class' => 'topology-setup'];

    /** @var string */
    protected $tag = 'div';

    /**
     * @param string $resource The name of the missing resource
     */
    public function __construct(private readonly string $resource)
    {
        $this->translationDomain = 'topology';
    }

    protected function assemble(): void
    {
        $this->addHtml(
            Html::tag('h2', $this->translate('Database not configured')),
            Html::tag('p', sprintf(
                $this->translate(
                    'The plans are stored in their own database, with the resource "%s". It does not exist yet.'
                ),
                $this->resource
            )),
            Html::tag('ol', [
                Html::tag('li', [
                    $this->translate(
                        'Create the database and a user, for example in phpMyAdmin or with the mysql client.'
                        . ' For PostgreSQL, see the documentation of the module.'
                    ),
                    Html::tag('pre', self::CREATE_DATABASE)
                ]),
                Html::tag('li', Html::sprintf(
                    $this->translate('Import the file %s of the module into this database, it creates the tables.'),
                    Html::tag('code', 'schema/mysql.schema.sql')
                )),
                Html::tag('li', Html::sprintf(
                    $this->translate('Create an SQL database resource with this database and user in %s.'),
                    new Link(
                        $this->translate('Configuration > Application > Resources'),
                        Url::fromPath('config/createresource')
                    )
                )),
                Html::tag('li', Html::sprintf(
                    $this->translate('Name it "%s", or choose another one in %s.'),
                    $this->resource,
                    new Link(
                        $this->translate('Configuration > Modules > topology > Database'),
                        Url::fromPath('topology/config/database')
                    )
                ))
            ])
        );
    }
}
