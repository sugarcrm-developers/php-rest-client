<?php

/**
 * ©[2026] SugarCRM Inc.  Licensed by SugarCRM under the Apache 2.0 license.
 */

namespace Sugarcrm\REST\Endpoint;

use Sugarcrm\REST\Endpoint\Abstracts\AbstractBpmAssetEndpoint;

/**
 * SugarBPM Process Definitions (.bpm)
 * @package Sugarcrm\REST\Endpoint
 */
class BpmProcess extends AbstractBpmAssetEndpoint
{
    public const MODULE = 'pmse_Project';

    public const EXPORT_ACTION = 'dproject';

    public const IMPORT_FIELD = 'project_import';

    public const FILE_EXTENSION = 'bpm';

    public const SELECTED_IDS_FIELD = 'selectedIds';

    /**
     * Imports a process definition. The result also carries br_warning and et_warning.
     * @param array $selectedIds dependency IDs as they appear in the file, to create as new records
     */
    public function import(string $filePath, array $selectedIds = [], ?string $uploadName = null): array
    {
        return $this->importFile($filePath, $uploadName, [
            self::SELECTED_IDS_FIELD => json_encode(array_values($selectedIds)),
        ]);
    }
}
