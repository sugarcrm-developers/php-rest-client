[![Coverage Status](https://coveralls.io/repos/github/sugarcrm-developers/php-rest-client/badge.svg?branch=main)](https://coveralls.io/github/sugarcrm-developers/php-rest-client?branch=main)
![Packagist Downloads](https://img.shields.io/packagist/dt/sugarcrm-developers/php-rest-client)
![Packagist Version](https://img.shields.io/packagist/v/sugarcrm-developers/php-rest-client)
# SugarCRM PHP REST Client

## Overview
A simple and intuitive Library for accessing a SugarCRM's REST v10+ API. Allows for Object Oriented design around accessing data from a SugarCRM system, so you can easily get your integration project underway.

## Usage
Add to any project using composer:
```
"require": {
    "sugarcrm-developers/php-rest-client": "^1.*"
}
```

### TLS certificate verification
TLS certificates are verified by default. To disable verification for a local development instance only, pass `false` as the third constructor argument. To trust a custom CA bundle, pass its file path:
```php
$client = new \Sugarcrm\REST\Client\SugarApi($server, $credentials);                 // verifies (default)
$client = new \Sugarcrm\REST\Client\SugarApi($server, $credentials, false);          // verification off (dev only)
$client = new \Sugarcrm\REST\Client\SugarApi($server, $credentials, '/path/ca.pem'); // custom CA bundle
```
Existing instances can use `setVerifyTls()` / `getVerifyTls()`.

### SugarBPM export and import
`bpmProcess`, `bpmBusinessRule` and `bpmEmailTemplate` export and import Process Definitions (`.bpm`), Business Rules (`.pbr`) and Email Templates (`.pet`) through Sugar's own SugarBPM import/export endpoints, so the files are the same ones the Sugar UI downloads and accepts:
```php
// Export
$rule = $client->bpmBusinessRule($id);
$data = $rule->export();              // decoded export document: metadata, project (and dependencies for processes)
$raw  = $rule->exportRaw();           // the file content exactly as Sugar sent it
$name = $rule->getExportFilename();   // "My_Rule.pbr", from Content-Disposition

// Import a business rule or email template
$result = $client->bpmEmailTemplate()->import('/path/Welcome.pet');                       // ['success' => true, 'id' => '…']

// Import a process, creating the chosen embedded dependencies (IDs as they appear in the file)
$result = $client->bpmProcess()->import($path, selectedIds: [$brId, $etId], uploadName: 'Lead_Routing.bpm');
// ['success' => true, 'id' => '…', 'br_warning' => false, 'et_warning' => false]
```
The upload name (by default the file's own name) must have the type's extension. Imported processes are always inactive. Sugar's API doesn't expose the importer's other options (keep names, keep IDs, update existing).

__Check out the [Wiki](https://github.com/sugarcrm-developers/php-rest-client/wiki)__ for detailed information on 
* Installation
* Usage
* Customization
* Included endpoints
* Architecture overview

## Developing the PHP REST Client

#### Requirements:
* v1.x
  * [php 8.0+](https://php.org/)
  * [Composer](https://getcomposer.org/)

#### Steps:
1. With PHP installed, navigate to the repo folder (rest-php-client) via terminal.
2. Run 'composer install'

### Contributing:
See [CONTRIBUTING](CONTRIBUTING.md) for how you can contribute changes back into this project.


