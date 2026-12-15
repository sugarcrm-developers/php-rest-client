<?php

/**
 * ©[2026] SugarCRM Inc.  Licensed by SugarCRM under the Apache 2.0 license.
 */

namespace Sugarcrm\REST\Endpoint;

use Sugarcrm\REST\Endpoint\Abstracts\AbstractBpmAssetEndpoint;

/**
 * SugarBPM Business Rules (.pbr)
 * @package Sugarcrm\REST\Endpoint
 */
class BpmBusinessRule extends AbstractBpmAssetEndpoint
{
    public const MODULE = 'pmse_Business_Rules';

    public const EXPORT_ACTION = 'brules';

    public const IMPORT_FIELD = 'businessrules_import';

    public const FILE_EXTENSION = 'pbr';

    public function import(string $filePath, ?string $uploadName = null): array
    {
        return $this->importFile($filePath, $uploadName);
    }
}
