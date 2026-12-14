<?php

namespace AlibabaCloud\Credentials\Tests\Unit\Providers;

use AlibabaCloud\Credentials\Credentials;
use AlibabaCloud\Credentials\Providers\CLIProfileCredentialsProvider;
use AlibabaCloud\Credentials\Providers\EcsRamRoleCredentialsProvider;
use AlibabaCloud\Credentials\Providers\OIDCRoleArnCredentialsProvider;
use AlibabaCloud\Credentials\Providers\RamRoleArnCredentialsProvider;
use AlibabaCloud\Credentials\Providers\SessionCredentialsProvider;
use AlibabaCloud\Credentials\Providers\StaticAKCredentialsProvider;
use AlibabaCloud\Credentials\Providers\StaticSTSCredentialsProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Credential acquisition path (credentialPath) production vectors.
 *
 * Each test asserts the path reported with the acquisition snapshot; the SDK
 * consumes the same snapshot to build the cp User-Agent token. STS/OIDC calls
 * are mocked through the Guzzle handler stack so no real cloud is contacted.
 *
 * @package AlibabaCloud\Credentials\Tests\Unit\Providers
 */
class CredentialPathTest extends TestCase
{
    /**
     * @before
     */
    protected function initialize()
    {
        parent::setUp();
        Credentials::cancelMock();
        $this->clearCredentialsCache();
        $this->clearEnv();
    }

    /**
     * @after
     */
    protected function cleanup()
    {
        $this->clearEnv();
        Credentials::cancelMock();
        $this->clearCredentialsCache();
    }

    private function clearEnv()
    {
        putenv('ALIBABA_CLOUD_ACCESS_KEY_ID');
        putenv('ALIBABA_CLOUD_ACCESS_KEY_SECRET');
        putenv('ALIBABA_CLOUD_SECURITY_TOKEN');
        putenv('ALIBABA_CLOUD_ROLE_ARN');
        putenv('ALIBABA_CLOUD_ROLE_SESSION_NAME');
        putenv('ALIBABA_CLOUD_OIDC_PROVIDER_ARN');
        putenv('ALIBABA_CLOUD_OIDC_TOKEN');
        putenv('ALIBABA_CLOUD_OIDC_TOKEN_FILE');
        putenv('ALIBABA_CLOUD_CLI_PROFILE_DISABLED');
    }

    private function clearCredentialsCache()
    {
        $reflection = new ReflectionClass(SessionCredentialsProvider::class);
        $property = $reflection->getProperty('credentialsCache');
        $property->setAccessible(true);
        $property->setValue(null, []);
    }

    private function setPrivateField($instance, $field, $value)
    {
        $reflection = new ReflectionClass($instance);
        $property = $reflection->getProperty($field);
        $property->setAccessible(true);
        $property->setValue($instance, $value);
    }

    private function stsResponse()
    {
        return [
            'RequestId' => '0000-0000',
            'Credentials' => [
                'AccessKeyId' => 'STS.AK',
                'AccessKeySecret' => 'STS.SECRET',
                'SecurityToken' => 'STS.TOKEN',
                'Expiration' => '2049-10-25T03:56:19Z',
            ],
        ];
    }

    private function cliProviderWith($inner)
    {
        $cli = new CLIProfileCredentialsProvider();
        $this->setPrivateField($cli, 'credentialsProvider', $inner);
        return $cli;
    }

    public function testParamsAccessKeyPath()
    {
        $provider = new StaticAKCredentialsProvider([
            'accessKeyId' => 'param-id',
            'accessKeySecret' => 'param-secret',
        ]);
        self::assertSame('p,a', $provider->getCredentials()->getCredentialPath());
    }

    public function testParamsStsPath()
    {
        $provider = new StaticSTSCredentialsProvider([
            'accessKeyId' => 'param-id',
            'accessKeySecret' => 'param-secret',
            'securityToken' => 'param-token',
        ]);
        self::assertSame('p,t', $provider->getCredentials()->getCredentialPath());
    }

    public function testEnvAccessKeyPath()
    {
        putenv('ALIBABA_CLOUD_ACCESS_KEY_ID=env-id');
        putenv('ALIBABA_CLOUD_ACCESS_KEY_SECRET=env-secret');

        $provider = new StaticAKCredentialsProvider([]);
        self::assertSame('e,a', $provider->getCredentials()->getCredentialPath());
    }

    public function testEnvStsPath()
    {
        putenv('ALIBABA_CLOUD_ACCESS_KEY_ID=env-id');
        putenv('ALIBABA_CLOUD_ACCESS_KEY_SECRET=env-secret');
        putenv('ALIBABA_CLOUD_SECURITY_TOKEN=env-token');

        $provider = new StaticSTSCredentialsProvider([]);
        self::assertSame('e,t', $provider->getCredentials()->getCredentialPath());
    }

    public function testMixedMaterialPath()
    {
        putenv('ALIBABA_CLOUD_ACCESS_KEY_ID=env-id');
        putenv('ALIBABA_CLOUD_ACCESS_KEY_SECRET=env-secret');

        $provider = new StaticAKCredentialsProvider([
            'accessKeyId' => 'param-id',
        ]);
        self::assertSame('m,a', $provider->getCredentials()->getCredentialPath());
    }

    public function testInstanceRolePath()
    {
        $provider = new EcsRamRoleCredentialsProvider([
            'roleName' => 'test-role',
            'disableIMDSv1' => true,
        ]);
        Credentials::mockResponse(200, [], 'Token');
        Credentials::mockResponse(200, [], [
            'Code' => 'Success',
            'AccessKeyId' => 'ecs-ak',
            'AccessKeySecret' => 'ecs-secret',
            'SecurityToken' => 'ecs-token',
            'Expiration' => '2049-10-01 00:00:00',
        ]);

        self::assertSame('i,f,t', $provider->getCredentials()->getCredentialPath());
    }

    public function testOidcEnvTokenPath()
    {
        putenv('ALIBABA_CLOUD_OIDC_TOKEN=raw-env-token');
        Credentials::mockResponse(200, [], $this->stsResponse());

        $provider = new OIDCRoleArnCredentialsProvider([
            'roleArn' => 'acs:ram::1234567890123456:role/oidc',
            'oidcProviderArn' => 'acs:ram::1234567890123456:oidc-provider/env',
            'roleSessionName' => 'oidc-env-token',
        ]);

        self::assertSame('e,w,t', $provider->getCredentials()->getCredentialPath());
    }

    public function testOidcEnvFilePath()
    {
        $file = tempnam(__DIR__, 'oidc-token-');
        file_put_contents($file, 'raw-file-token');
        putenv('ALIBABA_CLOUD_OIDC_TOKEN_FILE=' . $file);
        Credentials::mockResponse(200, [], $this->stsResponse());

        try {
            $provider = new OIDCRoleArnCredentialsProvider([
                'roleArn' => 'acs:ram::1234567890123456:role/oidc',
                'oidcProviderArn' => 'acs:ram::1234567890123456:oidc-provider/env-file',
                'roleSessionName' => 'oidc-env-file',
            ]);

            self::assertSame('e,o,w,t', $provider->getCredentials()->getCredentialPath());
        } finally {
            unlink($file);
        }
    }

    public function testCliProfileAccessKeyPath()
    {
        $cli = $this->cliProviderWith(new StaticAKCredentialsProvider([
            'accessKeyId' => 'cli-id',
            'accessKeySecret' => 'cli-secret',
        ]));

        self::assertSame('c,a', $cli->getCredentials()->getCredentialPath());
    }

    public function testCliProfileAssumeRolePath()
    {
        Credentials::mockResponse(200, [], $this->stsResponse());
        $inner = new RamRoleArnCredentialsProvider([
            'credentialsProvider' => new StaticAKCredentialsProvider([
                'accessKeyId' => 'cli-id',
                'accessKeySecret' => 'cli-secret',
            ]),
            'roleArn' => 'acs:ram::1234567890123456:role/one',
            'roleSessionName' => 'cli-one',
        ]);
        $cli = $this->cliProviderWith($inner);

        self::assertSame('c,a,r,t', $cli->getCredentials()->getCredentialPath());
    }

    public function testCliProfileNestedAssumeRolePath()
    {
        Credentials::mockResponse(200, [], $this->stsResponse());
        Credentials::mockResponse(200, [], $this->stsResponse());
        $inner = new RamRoleArnCredentialsProvider([
            'credentialsProvider' => new StaticAKCredentialsProvider([
                'accessKeyId' => 'cli-id',
                'accessKeySecret' => 'cli-secret',
            ]),
            'roleArn' => 'acs:ram::1234567890123456:role/inner',
            'roleSessionName' => 'cli-inner',
        ]);
        $outer = new RamRoleArnCredentialsProvider([
            'credentialsProvider' => $inner,
            'roleArn' => 'acs:ram::1234567890123456:role/outer',
            'roleSessionName' => 'cli-outer',
        ]);
        $cli = $this->cliProviderWith($outer);

        self::assertSame('c,a,r,t,r,t', $cli->getCredentials()->getCredentialPath());
    }

    public function testEnvAccessKeyAssumeRolePath()
    {
        putenv('ALIBABA_CLOUD_ACCESS_KEY_ID=env-id');
        putenv('ALIBABA_CLOUD_ACCESS_KEY_SECRET=env-secret');
        Credentials::mockResponse(200, [], $this->stsResponse());

        $provider = new RamRoleArnCredentialsProvider([
            'credentialsProvider' => new StaticAKCredentialsProvider([]),
            'roleArn' => 'acs:ram::1234567890123456:role/env-ak',
            'roleSessionName' => 'env-ak',
        ]);

        self::assertSame('e,a,r,t', $provider->getCredentials()->getCredentialPath());
    }

    public function testEnvStsAssumeRolePath()
    {
        putenv('ALIBABA_CLOUD_ACCESS_KEY_ID=env-id');
        putenv('ALIBABA_CLOUD_ACCESS_KEY_SECRET=env-secret');
        putenv('ALIBABA_CLOUD_SECURITY_TOKEN=env-token');
        Credentials::mockResponse(200, [], $this->stsResponse());

        $provider = new RamRoleArnCredentialsProvider([
            'credentialsProvider' => new StaticSTSCredentialsProvider([]),
            'roleArn' => 'acs:ram::1234567890123456:role/env-sts',
            'roleSessionName' => 'env-sts',
        ]);

        self::assertSame('e,t,r,t', $provider->getCredentials()->getCredentialPath());
    }

    public function testLegacyProviderWithoutPathIsEmpty()
    {
        $provider = new StaticAKCredentialsProvider([
            'accessKeyId' => 'param-id',
            'accessKeySecret' => 'param-secret',
        ]);
        self::assertSame('p,a', $provider->getCredentials()->getCredentialPath());

        // A snapshot built without a path keeps the field absent so SDKs fall
        // back to provider-name inference.
        $snapshot = new \AlibabaCloud\Credentials\Providers\Credentials([
            'accessKeyId' => 'id',
            'accessKeySecret' => 'secret',
        ]);
        self::assertNull($snapshot->getCredentialPath());
    }

    public function testCredentialModelCarriesSnapshotPath()
    {
        $credential = new \AlibabaCloud\Credentials\Credential([
            'type' => 'access_key',
            'access_key_id' => 'id',
            'access_key_secret' => 'secret',
        ]);

        $model = $credential->getCredential();
        self::assertSame('p,a', $model->getCredentialPath());
        self::assertSame('p,a', $model->toMap()['credentialPath']);
        self::assertSame('p,a', $credential->getCredentialPath());
    }

    public function testCredentialModelFromMapRoundTrip()
    {
        $model = \AlibabaCloud\Credentials\Credential\CredentialModel::fromMap([
            'credentialPath' => 'e,a,r,t',
        ]);
        self::assertSame('e,a,r,t', $model->getCredentialPath());

        $empty = new \AlibabaCloud\Credentials\Credential\CredentialModel([]);
        self::assertArrayNotHasKey('credentialPath', $empty->toMap());
    }

    public function testOidcParamTokenPath()
    {
        Credentials::mockResponse(200, [], $this->stsResponse());

        $provider = new OIDCRoleArnCredentialsProvider([
            'roleArn' => 'acs:ram::1234567890123456:role/oidc',
            'oidcProviderArn' => 'acs:ram::1234567890123456:oidc-provider/param',
            'oidcToken' => 'raw-param-token',
            'roleSessionName' => 'oidc-param-token',
        ]);

        self::assertSame('p,w,t', $provider->getCredentials()->getCredentialPath());
    }

    public function testOidcParamFilePath()
    {
        $file = tempnam(__DIR__, 'oidc-token-');
        file_put_contents($file, 'raw-param-file-token');
        Credentials::mockResponse(200, [], $this->stsResponse());

        try {
            $provider = new OIDCRoleArnCredentialsProvider([
                'roleArn' => 'acs:ram::1234567890123456:role/oidc',
                'oidcProviderArn' => 'acs:ram::1234567890123456:oidc-provider/param-file',
                'oidcTokenFilePath' => $file,
                'roleSessionName' => 'oidc-param-file',
            ]);

            self::assertSame('p,o,w,t', $provider->getCredentials()->getCredentialPath());
        } finally {
            unlink($file);
        }
    }

    public function testHelperSourceMatchingAndRewriting()
    {
        $path = \AlibabaCloud\Credentials\Utils\CredentialPath::class;

        foreach (['p', 'e', 'j', 's', 'c', 'i', 'o', 'h', 'x', 'm', 'k', 'u'] as $token) {
            self::assertTrue($path::matchedSource($token));
        }
        self::assertFalse($path::matchedSource('z'));
        self::assertFalse($path::matchedSource(''));

        self::assertSame('', $path::rewriteSource('', 'c'));
        self::assertSame('c,a', $path::rewriteSource('e,a', 'c'));
        self::assertSame('c,custom,a', $path::rewriteSource('custom,a', 'c'));

        self::assertSame('c,t', $path::fromProfile('', 'c', 'token'));
        self::assertSame('c,a', $path::fromProfile('', 'c', ''));
        self::assertSame('e,a,r,t', $path::fromProfile('e,a,r,t', 's', 'token'));
        self::assertSame('c,t,r,t', $path::fromProfile('p,t,r,t', 'c', 'token'));
        self::assertSame('m,t', $path::fromProfile('m,t', 'c', 'token'));
        self::assertSame('i,f,t', $path::fromProfile('i,f,t', 'c', 'token'));

        self::assertSame('u,r,t', $path::appendAction('', 'r', 't'));
        self::assertSame('e,a,r,t', $path::appendAction('e,a', 'r', 't'));
        self::assertSame('p,a,r,t,r,t', $path::appendAction('p,a,r,t', 'r', 't'));

        self::assertSame('p', $path::materialSource(2, 0));
        self::assertSame('e', $path::materialSource(0, 2));
        self::assertSame('m', $path::materialSource(1, 1));
        self::assertSame('t', $path::materialType('token'));
        self::assertSame('a', $path::materialType(null));
    }
}
