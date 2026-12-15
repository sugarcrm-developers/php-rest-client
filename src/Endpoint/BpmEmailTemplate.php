<?php

/**
 * ©[2026] SugarCRM Inc.  Licensed by SugarCRM under the Apache 2.0 license.
 */

namespace Sugarcrm\REST\Endpoint;

use Sugarcrm\REST\Endpoint\Abstracts\AbstractBpmAssetEndpoint;

/**
 * SugarBPM Email Templates (.pet)
 * @package Sugarcrm\REST\Endpoint
 */
class BpmEmailTemplate extends AbstractBpmAssetEndpoint
{
    public const MODULE = 'pmse_Emails_Templates';

    public const EXPORT_ACTION = 'etemplate';

    public const IMPORT_FIELD = 'emailtemplates_import';

    public const FILE_EXTENSION = 'pet';

    public function import(string $filePath, ?string $uploadName = null): array
    {
        return $this->importFile($filePath, $uploadName);
    }
}
