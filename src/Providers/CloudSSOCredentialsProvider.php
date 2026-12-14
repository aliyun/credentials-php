<?php

namespace AlibabaCloud\Credentials\Providers;

use AlibabaCloud\Credentials\Request\Request;
use AlibabaCloud\Credentials\Credential\RefreshResult;
use AlibabaCloud\Credentials\Utils\CredentialPath;
use GuzzleHttp\Psr7\Uri;
use InvalidArgumentException;
use RuntimeException;

/**
 * @internal This class is intended for internal use within the package.
 * Class CloudSSOCredentialsProvider
 *
 * @package AlibabaCloud\Credentials\Providers
 */
class CloudSSOCredentialsProvider extends SessionCredentialsProvider
{
    /**
     * @var string
     */
    private $signInUrl;

    private $loadSession;
    private $sessionCacheKey;

    /**
     * @var string
     */
    private $accountId;

    /**
     * @var string
     */
    private $accessConfig;

    /**
     * @var string
     */
    private $accessToken;

    /**
     * @var int
     */
    private $accessTokenExpire;

    /**
     * @var int
     */
    private $connectTimeout = 5;

    /**
     * @var int
     */
    private $readTimeout = 10;

    /**
     * CloudSSOCredentialsProvider constructor.
     *
     * @param array $params
     * @param array $options
     */
    public function __construct(array $params = [], array $options = [])
    {
        $this->filterOptions($options);
        $this->filterParams($params);
    }

    private function filterOptions(array $options)
    {
        if (isset($options['connectTimeout'])) {
            $this->connectTimeout = $options['connectTimeout'];
        }

        if (isset($options['readTimeout'])) {
            $this->readTimeout = $options['readTimeout'];
        }
    }

    private function filterParams(array $params)
    {
        $this->sessionCacheKey = isset($params['sessionCacheKey']) ? $params['sessionCacheKey'] : null;
        $this->loadSession = isset($params['loadSession']) ? $params['loadSession'] : null;
        $this->signInUrl = isset($params['signInUrl']) ? $params['signInUrl'] : null;
        $this->accountId = isset($params['accountId']) ? $params['accountId'] : null;
        $this->accessConfig = isset($params['accessConfig']) ? $params['accessConfig'] : null;
        $this->accessToken = isset($params['accessToken']) ? $params['accessToken'] : null;
        $this->accessTokenExpire = isset($params['accessTokenExpire']) ? (int) $params['accessTokenExpire'] : 0;

        if ($this->loadSession === null && (empty($this->accessToken) || $this->accessTokenExpire <= time())) {
            throw new InvalidArgumentException('CloudSSO access token is empty or expired, please re-login with cli.');
        }

        if (($this->loadSession === null && empty($this->signInUrl)) || empty($this->accountId) || empty($this->accessConfig)) {
            throw new InvalidArgumentException('CloudSSO sign in url, account id, and access config cannot be empty.');
        }
    }

    /**
     * @return RefreshResult
     * @throws RuntimeException
     */
    public function refreshCredentials()
    {
        $session = $this->loadSession === null ? null : call_user_func($this->loadSession);
        $parsedUrl = parse_url($session === null ? $this->signInUrl : $session['sign_in_url']);
        $accessToken = $session === null ? $this->accessToken : $session['access_token'];
        $scheme = isset($parsedUrl['scheme']) ? $parsedUrl['scheme'] : 'https';
        $host = isset($parsedUrl['host']) ? $parsedUrl['host'] : '';

        $requestUrl = $scheme . '://' . $host . '/cloud-credentials';

        $body = json_encode([
            'AccountId' => $this->accountId,
            'AccessConfigurationId' => $this->accessConfig,
        ]);

        $options = [
            'http_errors' => false,
            'connect_timeout' => $this->connectTimeout,
            'read_timeout' => $this->readTimeout,
            'headers' => [
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $accessToken,
            ],
            'body' => $body,
        ];

        $result = Request::createClient()->request('POST', $requestUrl, $options);

        if ($result->getStatusCode() !== 200) {
            throw new RuntimeException('Get session token from CloudSSO failed, statusCode: '
                . $result->getStatusCode() . ', result: ' . (string) $result->getBody());
        }

        $json = json_decode((string) $result->getBody(), true);
        if (!isset($json['CloudCredential'])) {
            throw new RuntimeException('Get session token from CloudSSO failed, fail to get credentials.');
        }

        $credentials = $json['CloudCredential'];
        if (!isset($credentials['AccessKeyId']) || !isset($credentials['AccessKeySecret'])
            || !isset($credentials['SecurityToken'])) {
            throw new RuntimeException('Get session token from CloudSSO failed, fail to get credentials.');
        }

        $expiration = \strtotime($credentials['Expiration']);

        return new RefreshResult(new Credentials([
            'accessKeyId' => $credentials['AccessKeyId'],
            'accessKeySecret' => $credentials['AccessKeySecret'],
            'securityToken' => $credentials['SecurityToken'],
            'expiration' => $expiration,
            'providerName' => $this->getProviderName(),
            'credentialPath' => CredentialPath::SOURCE_PARAMS . ',' . CredentialPath::ACTION_CLOUD_SSO . ',' . CredentialPath::TYPE_STS,
        ]), $this->getStaleTime($expiration));
    }

    public function key()
    {
        return 'cloud_sso#' . ($this->sessionCacheKey === null ? $this->signInUrl : 'session#' . $this->sessionCacheKey) . '#' . $this->accountId . '#' . $this->accessConfig;
    }

    public function getProviderName()
    {
        return 'cloud_sso';
    }
}
