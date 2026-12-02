<?php

namespace OCA\TickyCRM\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version0020Date20261202 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        $schema = $schemaClosure();
        $entries = $schema->getTable('ticky_time_entries');
        if ($entries->hasColumn('locked_at')) {
            return null;
        }
        $entries->addColumn('locked_at', 'datetime', ['notnull' => false]);

        // Prevent cascading deletes or attribution changes for finalized entries.
        foreach ([
            'client' => ['locked_client_id', 'ticky_clients'],
            'project' => ['locked_project_id', 'ticky_projects'],
            'activity' => ['locked_activity_type_id', 'ticky_activity_types'],
        ] as $name => [$column, $table]) {
            $entries->addColumn($column, 'integer', ['unsigned' => true, 'notnull' => false]);
            $entries->addIndex([$column], "ticky_time_lock_{$name}_idx");
            $entries->addForeignKeyConstraint($schema->getTable($table), [$column], ['id'], ['onDelete' => 'RESTRICT'], "ticky_time_lock_{$name}_fk");
        }

        return $schema;
    }
}
