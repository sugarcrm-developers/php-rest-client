<?php

/**
 * ©[2025] SugarCRM Inc.  Licensed by SugarCRM under the Apache 2.0 license.
 */

namespace Sugarcrm\REST\Client;

use GuzzleHttp\Client;
use MRussell\REST\Auth\AuthControllerInterface;
use Psr\Http\Message\MessageInterface;
use Sugarcrm\REST\Endpoint\Generic;
use Sugarcrm\REST\Endpoint\Integrate;
use Sugarcrm\REST\Endpoint\BpmBusinessRule;
use Sugarcrm\REST\Endpoint\BpmEmailTemplate;
use Sugarcrm\REST\Endpoint\BpmProcess;
use Sugarcrm\REST\Endpoint\MLPackage;
use Sugarcrm\REST\Endpoint\ModuleLoader;
use Sugarcrm\REST\Endpoint\Ping;
use Sugarcrm\REST\Endpoint\Rest;
use Sugarcrm\REST\Endpoint\Smart;
use Sugarcrm\REST\Endpoint\SugarBean;
use Sugarcrm\REST\Endpoint\ModuleFilter;
use Sugarcrm\REST\Endpoint\Search;
use Sugarcrm\REST\Endpoint\Metadata;
use Sugarcrm\REST\Endpoint\Me;
use Sugarcrm\REST\Endpoint\Bulk;
use Sugarcrm\REST\Endpoint\OAuth2Token;
use Sugarcrm\REST\Endpoint\Note;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use MRussell\REST\Client\AbstractClient;
use Sugarcrm\REST\Auth\SugarOAuthController;
use Sugarcrm\REST\Endpoint\Provider\SugarEndpointProvider;

/**
 * The default Sugar 7 REST v10 API implementation
 * @package Sugarcrm\REST\Client\Abstracts\AbstractClient
 * @method Ping ping()
 * @method SugarBean module(string $module = '', string $id = '')
 * @method ModuleFilter list(string $module = '')
 * @method Search search()
 * @method Metadata metadata(string $module = '')
 * @method Me me()
 * @method Generic enum(string $module = '', string $field = '')
 * @method Bulk bulk()
 * @method OAuth2Token oauth2Token() - Use login()
 * @method OAuth2Token oauth2Refresh() - Use refresh()
 * @method Generic oauth2Logout() - Use logout()
 * @method Smart oauth2Sudo(string $user = '') - Use sudo()
 * @method Note note(string $id = null) -
 * @method ModuleLoader moduleLoader() -
 * @method MLPackage mlp(string $id = null)
 * @method BpmProcess bpmProcess(string $id = null)
 * @method BpmBusinessRule bpmBusinessRule(string $id = null)
 * @method BpmEmailTemplate bpmEmailTemplate(string $id = null)
 * @method Integrate integrate(string $module = '', string $id = '')
 * @method Rest rest(string $endpoint = '')
 */
class SugarApi extends AbstractClient implements PlatformAwareInterface
{
    use PlatformAwareTrait {
        setPlatform as private setRawPlatform;
    }

    public const PLATFORM_BASE = 'base';

    public const API_VERSION = "11";

    public const API_URL = '/rest/v%s/';

    protected static string $_DEFAULT_PLATFORM = self::PLATFORM_BASE;

    /**
     * The API Version to be used.
     * Defaults to 10 (for v10), but can be any number above 10,
     * since customizing API allows for additional versioning to allow for duplicate endpoints
     */
    protected string $version = self::API_VERSION;

    /**
     * TLS certificate verification for HTTP requests.
     * true (default) verifies against the system CA bundle, false disables verification (local development only),
     * and a string is treated as the path to a custom CA bundle.
     * @var bool|string
     */
    protected bool|string $verifyTls = true;

    /**
     * @var SugarOAuthController
     */
    protected AuthControllerInterface $auth;

    /**
     * Given a sugarcrm server/instance generate the Rest/v10 API Url
     * @param $instance
     * @param int $version
     */
    public static function configureApiUrl($instance, $version = null): string
    {
        $url = 0;
        $version = ($version === null ? self::API_VERSION : $version);
        $instance = preg_replace('/\/rest\/v.+/', '', $instance);
        $url = rtrim($instance, "/") . sprintf(self::API_URL, $version);
        if (preg_match('/^(http|https):\/\//i', $url) === 0) {
            $url = "http://" . $url;
        }

        return $url;
    }

    /**
     * @param string|array $server
     * @param array $credentials
     * @param bool|string $verifyTls Verify TLS certificates (default true). Pass false to disable for local development only,
     *                               or a path to a CA bundle.
     */
    public function __construct($server = '', array $credentials = [], bool|string $verifyTls = true)
    {
        parent::__construct();
        $this->setVerifyTls($verifyTls);
        $this->init();
        if (empty($server) && !empty($this->server)) {
            $server = $this->getServer();
        }

        if (!empty($server)) {
            $this->setServer($server);
        }

        $this->setPlatform(static::$_DEFAULT_PLATFORM);
        if (!empty($credentials)) {
            $this->updateAuthCredentials($credentials);
        }
    }

    protected function initHttpClient(): void
    {
        $this->httpClient = new Client([
            'handler' => $this->getHandlerStack(),
            'verify' => $this->verifyTls,
        ]);
    }

    /**
     * Set TLS certificate verification for this client instance.
     * @param bool|string $verify true to verify (default), false to disable (local development only), or a CA bundle path
     */
    public function setVerifyTls(bool|string $verify): static
    {
        $this->verifyTls = $verify;
        $this->initHttpClient();
        return $this;
    }

    /**
     * @return bool|string
     */
    public function getVerifyTls(): bool|string
    {
        return $this->verifyTls;
    }

    /**
     * Setup the default Auth Controller and EndpointProvider
     */
    protected function init(): void
    {
        $self = $this;
        $this->getHandlerStack()->push(Middleware::mapRequest(function (Request $request) use ($self): MessageInterface {
            $request = $request->withHeader('User-Agent', 'SugarCRM-REST-PHP-Client');
            return $request->withHeader('X-Sugar-Platform', $self->getPlatform());
        }), 'sugarPlatformHeader');
        $this->initEndpointProvider();
        $this->initAuthProvider();
    }

    protected function initEndpointProvider(): void
    {
        $this->setEndpointProvider(new SugarEndpointProvider());
    }

    protected function initAuthProvider(): void
    {
        $this->setAuth(new SugarOAuthController());

        $Auth = $this->getAuth();
        $Auth->setActionEndpoint('authenticate', $this->oauth2Token());
        $Auth->setActionEndpoint('refresh', $this->oauth2Refresh());
        $Auth->setActionEndpoint('logout', $this->oauth2Logout());
        $Auth->setActionEndpoint('sudo', $this->oauth2Sudo());
    }

    /**
     * @inheritdoc
     */
    protected function setAPIUrl(): static
    {
        $this->apiURL = self::configureApiUrl($this->server, $this->version);
        $Auth = $this->getAuth();
        foreach ($Auth->getActions() as $action) {
            $EP = $Auth->getActionEndpoint($action);
            $EP->setBaseUrl($this->apiURL);
        }

        return $this;
    }

    /**
     * @return mixed|SugarApi
     */
    public function setPlatform(string $platform): self
    {
        $this->setRawPlatform($platform);
        $this->updateAuthCredentials();
        return $this;
    }

    /**
     * Method to update credentials on Auth controller, with current platform
     * @return void
     */
    protected function updateAuthCredentials(array $creds = [])
    {
        if (!isset($creds[SugarOAuthController::OAUTH_PROP_PLATFORM])) {
            $creds[SugarOAuthController::OAUTH_PROP_PLATFORM] = $this->getPlatform();
        }

        $this->getAuth()->updateCredentials($creds);
    }

    /**
     * Helper Method to Login to Sugar Instance
     */
    public function login($username = null, $password = null): bool
    {
        $creds = [];
        if ($username !== null) {
            $creds['username'] = $username;
        }

        if ($password !== null) {
            $creds['password'] = $password;
        }

        $this->updateAuthCredentials($creds);
        return $this->getAuth()->authenticate();
    }

    /**
     * Helper Method to Refresh Authentication Token
     */
    public function refreshToken(): bool
    {
        $creds = $this->getAuth()->getCredentials();
        if (isset($creds['client_id']) && isset($creds['client_secret'])) {
            return $this->getAuth()->refresh();
        }

        return false;
    }

    /**
     * Helper method to Logout of API
     * @codeCoverageIgnore
     */
    public function logout(): bool
    {
        return $this->getAuth()->logout();
    }

    /**
     * Helper method to Sudo to new user
     * @param $user string
     * @codeCoverageIgnore
     */
    public function sudo(string $user): bool
    {
        return $this->getAuth()->sudo($user);
    }

    /**
     * Check if authenticated, and attempt Refresh/Login if not
     */
    public function isAuthenticated(): bool
    {
        $Auth = $this->getAuth();
        $ret = true;
        if (!$Auth->isAuthenticated() && !$this->refreshToken()) {
            $ret = $this->login();
        }

        return $ret;
    }
}
