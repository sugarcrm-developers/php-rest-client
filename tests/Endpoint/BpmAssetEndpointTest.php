<?php

/**
 * ©[2026] SugarCRM Inc.  Licensed by SugarCRM under the Apache 2.0 license.
 */

namespace Sugarcrm\REST\Tests\Endpoint;

use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\MultipartStream;
use GuzzleHttp\Psr7\Response;
use MRussell\REST\Exception\Endpoint\EndpointException;
use MRussell\REST\Exception\Endpoint\MissingModelId;
use PHPUnit\Framework\TestCase;
use Sugarcrm\REST\Endpoint\Abstracts\AbstractBpmAssetEndpoint;
use Sugarcrm\REST\Endpoint\BpmBusinessRule;
use Sugarcrm\REST\Endpoint\BpmEmailTemplate;
use Sugarcrm\REST\Endpoint\BpmProcess;
use Sugarcrm\REST\Tests\Stubs\Client\Client;

/**
 * @coversDefaultClass \Sugarcrm\REST\Endpoint\Abstracts\AbstractBpmAssetEndpoint
 */
class BpmAssetEndpointTest extends TestCase
{
    protected Client $client;

    /**
     * @var string[]
     */
    protected array $files = [];

    protected function setUp(): void
    {
        $this->client = new Client();
        parent::setUp();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        $this->client->container = [];
        $this->client->mockResponses->reset();
        parent::tearDown();
    }

    public static function assetTypes(): array
    {
        return [
            'process' => ['bpmProcess', BpmProcess::class, 'pmse_Project', 'dproject', 'project_import', 'bpm'],
            'business rule' => ['bpmBusinessRule', BpmBusinessRule::class, 'pmse_Business_Rules', 'brules', 'businessrules_import', 'pbr'],
            'email template' => ['bpmEmailTemplate', BpmEmailTemplate::class, 'pmse_Emails_Templates', 'etemplate', 'emailtemplates_import', 'pet'],
        ];
    }

    /**
     * @dataProvider assetTypes
     * @covers ::__construct
     * @covers ::setUrlArgs
     * @covers ::export
     * @covers ::exportRaw
     * @covers ::getExportFilename
     * @covers ::configureURL
     * @covers ::parseContentDispositionFilename
     */
    public function testExport(string $endpoint, string $class, string $module, string $action): void
    {
        $body = "{\n    \"metadata\": {\"Name\": \"x\"},\n    \"project\": {\"id\": \"rec1\", \"name\": \"My Asset\"}\n}";
        $this->client->mockResponses->append(new Response(200, [
            'Content-Disposition' => 'attachment; filename="My_Asset.ext"',
        ], $body));

        $asset = $this->client->$endpoint('rec1');
        $this->assertInstanceOf($class, $asset);
        $this->assertEquals(['metadata' => ['Name' => 'x'], 'project' => ['id' => 'rec1', 'name' => 'My Asset']], $asset->export());
        $this->assertEquals('My_Asset.ext', $asset->getExportFilename());

        $request = $this->client->mockResponses->getLastRequest();
        $this->assertEquals('GET', $request->getMethod());
        $this->assertEquals("/rest/v11/$module/rec1/$action", $request->getUri()->getPath());
        $this->assertEquals('', $request->getUri()->getQuery());

        $this->client->mockResponses->append(new Response(200, [], $body));
        $this->assertSame($body, $asset->exportRaw());
        $this->assertNull($asset->getExportFilename());
    }

    /**
     * @covers ::parseContentDispositionFilename
     */
    public function testExportFilenameForms(): void
    {
        $headers = [
            "attachment; filename*=UTF-8''Lead%20Routing.bpm" => 'Lead Routing.bpm',
            'attachment; filename=Lead_Routing.bpm' => 'Lead_Routing.bpm',
            'attachment; filename="Lead_Routing.bpm"; size=10' => 'Lead_Routing.bpm',
            'attachment' => null,
        ];
        foreach ($headers as $header => $expected) {
            $this->client->mockResponses->append(new Response(200, ['Content-Disposition' => $header], '{"project":{}}'));
            $asset = $this->client->bpmProcess('p1');
            $asset->export();
            $this->assertSame($expected, $asset->getExportFilename(), $header);
        }
    }

    /**
     * @covers ::exportRaw
     */
    public function testExportNeedsARecordId(): void
    {
        $this->expectException(MissingModelId::class);
        try {
            $this->client->bpmBusinessRule()->export();
        } finally {
            $this->assertEmpty($this->client->container);
        }
    }

    /**
     * @covers ::export
     */
    public function testExportRejectsABodyThatIsNoExportDocument(): void
    {
        foreach (['<html>Server error</html>', '["a","b"]', ''] as $body) {
            $this->client->mockResponses->append(new Response(200, [], $body));
            try {
                $this->client->bpmEmailTemplate('e1')->export();
                $this->fail("No exception for body '$body'");
            } catch (EndpointException $e) {
                $this->assertStringContainsString('pmse_Emails_Templates returned no export document', $e->getMessage());
                $this->assertStringContainsString($body, $e->getMessage());
            }
        }
    }

    /**
     * @dataProvider assetTypes
     * @covers ::importFile
     * @covers ::configureURL
     * @covers ::configureRequest
     * @covers ::configureFileUploadQueryParams
     * @covers \Sugarcrm\REST\Endpoint\BpmProcess::import
     * @covers \Sugarcrm\REST\Endpoint\BpmBusinessRule::import
     * @covers \Sugarcrm\REST\Endpoint\BpmEmailTemplate::import
     */
    public function testImport(string $endpoint, string $class, string $module, string $action, string $field, string $extension): void
    {
        $file = $this->exportFile($extension);
        $result = ['success' => true, 'id' => 'new1'];
        if ($class === BpmProcess::class) {
            $result += ['br_warning' => false, 'et_warning' => true];
        }

        $this->client->mockResponses->append(new Response(200, [], json_encode([$field => $result])));

        $asset = $this->client->$endpoint();
        $this->assertEquals($result, $class === BpmProcess::class
            ? $asset->import($file, ['old-br', 'old-et'])
            : $asset->import($file));

        $request = $this->client->mockResponses->getLastRequest();
        $this->assertEquals('POST', $request->getMethod());
        $this->assertEquals("/rest/v11/$module/file/$field", $request->getUri()->getPath());
        $this->assertEquals('', $request->getUri()->getQuery());
        $this->assertInstanceOf(MultipartStream::class, $request->getBody());
        $this->assertStringStartsWith('multipart/form-data; boundary=', $request->getHeaderLine('Content-Type'));

        $parts = $this->multipartParts((string) $request->getBody());
        $fileParts = array_filter($parts, fn(array $part) => isset($part['filename']));
        $this->assertCount(1, $fileParts);
        $filePart = reset($fileParts);
        $this->assertEquals($field, $filePart['name']);
        $this->assertEquals(basename($file), $filePart['filename']);
        $this->assertEquals(file_get_contents($file), $filePart['contents']);

        $textParts = array_column(array_filter($parts, fn(array $part) => !isset($part['filename'])), 'contents', 'name');
        if ($class === BpmProcess::class) {
            $this->assertEquals(['selectedIds' => '["old-br","old-et"]'], $textParts);
        } else {
            $this->assertEquals([], $textParts);
        }
    }

    /**
     * @covers ::importFile
     * @covers \Sugarcrm\REST\Endpoint\BpmProcess::import
     */
    public function testImportUsesTheUploadNameAndSendsEmptySelectedIds(): void
    {
        $file = $this->exportFile('tmp');
        $this->client->mockResponses->append(new Response(200, [], '{"project_import":{"success":true,"id":"p9"}}'));
        $this->assertEquals(['success' => true, 'id' => 'p9'], $this->client->bpmProcess()->import($file, [], 'Lead_Routing.bpm'));

        $parts = $this->multipartParts((string) $this->client->mockResponses->getLastRequest()->getBody());
        $this->assertEquals('Lead_Routing.bpm', $parts[0]['filename']);
        $this->assertEquals(['name' => 'selectedIds', 'contents' => '[]'], $parts[1]);
    }

    /**
     * @covers ::importFile
     */
    public function testImportChecksTheExtensionBeforeSending(): void
    {
        $file = $this->exportFile('bpm');
        try {
            $this->client->bpmBusinessRule()->import($file);
            $this->fail('A .bpm file was accepted as a business rule');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('needs a .pbr file', $e->getMessage());
        }

        try {
            $this->client->bpmProcess()->import($file, [], 'Lead_Routing.BPM');
            $this->fail('An upload name with the wrong extension was accepted');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('needs a .bpm file', $e->getMessage());
        }

        $this->assertEmpty($this->client->container);
    }

    /**
     * @covers ::importFile
     */
    public function testImportNeedsAReadableFile(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Can't read the import file");
        try {
            $this->client->bpmEmailTemplate()->import('/no/such/file.pet');
        } finally {
            $this->assertEmpty($this->client->container);
        }
    }

    /**
     * @covers ::importFile
     */
    public function testImportRejectsAResponseWithoutTheResult(): void
    {
        $this->client->mockResponses->append(new Response(200, [], '<html><textarea>{"project_import":{}}</textarea></html>'));
        $this->expectException(EndpointException::class);
        $this->expectExceptionMessage('pmse_Project returned no import result');
        $this->client->bpmProcess()->import($this->exportFile('bpm'));
    }

    /**
     * @covers ::exportRaw
     * @covers ::importFile
     */
    public function testErrorResponsesUseTheNormalExceptionPath(): void
    {
        $error = json_encode(['error' => 'not_authorized', 'error_message' => 'No access to export']);
        $this->client->mockResponses->append(new Response(403, [], $error));
        try {
            $this->client->bpmProcess('p1')->export();
            $this->fail('403 on export threw nothing');
        } catch (ClientException $e) {
            $this->assertEquals(403, $e->getResponse()->getStatusCode());
            $this->assertEquals($error, (string) $e->getResponse()->getBody());
        }

        $this->client->mockResponses->append(new Response(404, [], json_encode(['error' => 'not_found'])));
        try {
            $this->client->bpmBusinessRule()->import($this->exportFile('pbr'));
            $this->fail('404 on import threw nothing');
        } catch (ClientException $e) {
            $this->assertEquals(404, $e->getResponse()->getStatusCode());
        }
    }

    /**
     * @covers ::setUrlArgs
     */
    public function testRecordActionsKeepWorking(): void
    {
        $this->client->mockResponses->append(new Response(200, [], '{"id":"p1","name":"Lead Routing"}'));
        $process = $this->client->bpmProcess('p1');
        $process->retrieve();
        $this->assertEquals('Lead Routing', $process->get('name'));
        $this->assertEquals('pmse_Project', $process->getModule());
        $request = $this->client->mockResponses->getLastRequest();
        $this->assertEquals('GET', $request->getMethod());
        $this->assertEquals('/rest/v11/pmse_Project/p1', $request->getUri()->getPath());
    }

    protected function exportFile(string $extension): string
    {
        $file = sys_get_temp_dir() . '/' . uniqid('bpm-test-') . ".$extension";
        file_put_contents($file, '{"project":{"name":"Lead Routing"}}');
        $this->files[] = $file;
        return $file;
    }

    /**
     * @return array<int, array{name: string, filename?: string, contents: string}>
     */
    protected function multipartParts(string $body): array
    {
        preg_match('/^--(\S+)/', $body, $boundary);
        $parts = [];
        foreach (array_slice(explode('--' . $boundary[1], $body), 1, -1) as $raw) {
            [$headers, $contents] = explode("\r\n\r\n", ltrim($raw, "\r\n"), 2);
            preg_match('/name="([^"]*)"/', $headers, $name);
            $part = ['name' => $name[1]];
            if (preg_match('/filename="([^"]*)"/', $headers, $filename)) {
                $part['filename'] = $filename[1];
            }

            $part['contents'] = substr($contents, 0, -2);
            $parts[] = $part;
        }

        return $parts;
    }
}
