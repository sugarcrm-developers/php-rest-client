<?php

/**
 * ©[2026] SugarCRM Inc.  Licensed by SugarCRM under the Apache 2.0 license.
 */

namespace Sugarcrm\REST\Endpoint\Abstracts;

use GuzzleHttp\Psr7\Request;
use MRussell\REST\Exception\Endpoint\EndpointException;
use MRussell\REST\Exception\Endpoint\MissingModelId;
use Sugarcrm\REST\Endpoint\SugarBean;

/**
 * Export and import of one SugarBPM asset type through core's import/export endpoints
 * - Export: GET <module>/<id>/<export action>, the raw export file in the body
 * - Import: POST <module>/file/<import field>, multipart with exactly one file part
 * @package Sugarcrm\REST\Endpoint\Abstracts
 */
abstract class AbstractBpmAssetEndpoint extends SugarBean
{
    public const MODULE = '';

    public const EXPORT_ACTION = '';

    public const IMPORT_FIELD = '';

    public const FILE_EXTENSION = '';

    public const BPM_ACTION_EXPORT = 'bpmExport';

    public const BPM_ACTION_IMPORT = 'bpmImport';

    protected string $_beanName = '';

    /**
     * Multipart parts of the pending import: the file part first, then any text parts
     */
    protected array $_importParts = [];

    protected ?string $_exportFilename = null;

    public function __construct(array $urlArgs = [], array $properties = [])
    {
        $this->_beanName = static::MODULE;
        parent::__construct($urlArgs, $properties);
        $this->_actions[self::BPM_ACTION_EXPORT] = 'GET';
        $this->_actions[self::BPM_ACTION_IMPORT] = 'POST';
    }

    /**
     * The module is fixed, so positional URL args start at the record ID: bpmProcess($id)
     * @inheritdoc
     */
    public function setUrlArgs(array $args): static
    {
        return parent::setUrlArgs(array_merge([self::BEAN_MODULE_URL_ARG => static::MODULE], $args));
    }

    /**
     * The decoded export document (metadata, project, dependencies)
     * @throws EndpointException when the body isn't a JSON object
     */
    public function export(): array
    {
        $body = $this->exportRaw();
        try {
            $document = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $document = null;
        }

        if (!is_array($document) || array_is_list($document)) {
            throw new EndpointException(sprintf(
                'SugarBPM export of %s returned no export document: %s',
                static::MODULE,
                substr($body, -200),
            ));
        }

        return $document;
    }

    /**
     * The export body exactly as the server sent it
     * @throws MissingModelId when no record ID is set
     */
    public function exportRaw(): string
    {
        if (empty($this->getId())) {
            throw new MissingModelId([self::BPM_ACTION_EXPORT, static::class]);
        }

        $this->_exportFilename = null;
        $this->setCurrentAction(self::BPM_ACTION_EXPORT);
        $this->execute();
        $response = $this->getResponse();
        $this->_exportFilename = $this->parseContentDispositionFilename($response->getHeaderLine('Content-Disposition'));
        return (string) $response->getBody();
    }

    /**
     * The filename the server suggested for the last export, if it sent one
     */
    public function getExportFilename(): ?string
    {
        return $this->_exportFilename;
    }

    /**
     * Uploads one export file and returns the import result, unwrapped from the import field key
     * @param array $textParts name => value, sent as extra non-file form fields
     * @throws \InvalidArgumentException before sending, when the file can't be read or the upload name has the wrong extension
     * @throws EndpointException when the response has no import result
     */
    protected function importFile(string $filePath, ?string $uploadName = null, array $textParts = []): array
    {
        $uploadName ??= basename($filePath);
        if (pathinfo($uploadName, PATHINFO_EXTENSION) !== static::FILE_EXTENSION) {
            throw new \InvalidArgumentException(sprintf(
                'A %s import needs a .%s file, got "%s".',
                static::MODULE,
                static::FILE_EXTENSION,
                $uploadName,
            ));
        }

        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new \InvalidArgumentException(sprintf('Can\'t read the import file "%s".', $filePath));
        }

        $this->_importParts = [[
            'name' => static::IMPORT_FIELD,
            'path' => $filePath,
            'filename' => $uploadName,
        ]];
        foreach ($textParts as $name => $value) {
            $this->_importParts[] = ['name' => $name, 'contents' => $value];
        }

        try {
            $this->setCurrentAction(self::BPM_ACTION_IMPORT);
            $this->execute();
        } finally {
            $this->_importParts = [];
        }

        $body = $this->getResponseBody();
        if (!is_array($body) || !is_array($body[static::IMPORT_FIELD] ?? null)) {
            throw new EndpointException(sprintf(
                'SugarBPM import into %s returned no import result: %s',
                static::MODULE,
                substr((string) $this->getResponse()->getBody(), -200),
            ));
        }

        return $body[static::IMPORT_FIELD];
    }

    /**
     * @inheritdoc
     */
    protected function configureURL(array $urlArgs): string
    {
        switch ($this->getCurrentAction()) {
            case self::BPM_ACTION_EXPORT:
                $urlArgs[self::MODEL_ACTION_VAR] = static::EXPORT_ACTION;
                break;
            case self::BPM_ACTION_IMPORT:
                $urlArgs[self::MODEL_ID_VAR] = self::BEAN_ACTION_FILE;
                $urlArgs[self::MODEL_ACTION_VAR] = static::IMPORT_FIELD;
                break;
        }

        return parent::configureURL($urlArgs);
    }

    /**
     * Import sends the multipart parts and no JSON body
     * @inheritdoc
     */
    protected function configureRequest(Request $request, $data): Request
    {
        if ($this->getCurrentAction() === self::BPM_ACTION_IMPORT && !empty($this->_importParts)) {
            $request = $this->configureFileUploadRequest($request, $this->_importParts);
            $data = null;
        }

        return parent::configureRequest($request, $data);
    }

    /**
     * Core's import endpoints take no query params; `format=sugar-html-json` would wrap the response in HTML
     */
    protected function configureFileUploadQueryParams(): array
    {
        if ($this->getCurrentAction() === self::BPM_ACTION_IMPORT) {
            return [];
        }

        return parent::configureFileUploadQueryParams();
    }

    protected function parseContentDispositionFilename(string $header): ?string
    {
        if (preg_match("/filename\\*\\s*=\\s*[^']*''([^;]+)/i", $header, $matches)) {
            return rawurldecode(trim($matches[1], " \""));
        }

        if (preg_match('/filename\s*=\s*"([^"]*)"|filename\s*=\s*([^;]+)/i', $header, $matches)) {
            $name = trim($matches[1] !== '' ? $matches[1] : $matches[2]);
            return $name === '' ? null : $name;
        }

        return null;
    }
}
