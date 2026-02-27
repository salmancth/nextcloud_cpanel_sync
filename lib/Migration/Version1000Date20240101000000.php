<?php

declare(strict_types=1);

namespace OCA\CpanelMail\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version1000Date20240101000000 extends SimpleMigrationStep {

    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        if (!$schema->hasTable('cpanelmail_mappings')) {
            $table = $schema->createTable('cpanelmail_mappings');

            $table->addColumn('id', Types::INTEGER, [
                'autoincrement' => true,
                'notnull'       => true,
            ]);
            $table->addColumn('nc_user_id', Types::STRING, [
                'notnull' => true,
                'length'  => 64,
            ]);
            $table->addColumn('email', Types::STRING, [
                'notnull' => true,
                'length'  => 255,
            ]);
            $table->addColumn('created_at', Types::INTEGER, [
                'notnull'  => true,
                'unsigned' => true,
            ]);
            $table->addColumn('updated_at', Types::INTEGER, [
                'notnull'  => true,
                'unsigned' => true,
            ]);

            $table->setPrimaryKey(['id']);
            $table->addUniqueIndex(['nc_user_id'], 'cpanelmail_nc_user_idx');
            $table->addIndex(['email'], 'cpanelmail_email_idx');
        }

        return $schema;
    }
}
