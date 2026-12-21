<?php

namespace AlibabaCloud\Credentials\Tests\Feature;

use AlibabaCloud\Credentials\Credential;
use AlibabaCloud\Credentials\Credentials;
use AlibabaCloud\Credentials\Tests\Unit\Ini\VirtualRsaKeyPairCredential;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use PHPUnit\Framework\TestCase;
use ReflectionException;
use RuntimeException;

/**
 * Class CredentialTest
 *
 * @package AlibabaCloud\Credentials\Tests\Feature
 */
class CredentialTest extends TestCase
{

    /**
     * @throws GuzzleException
     * @throws ReflectionException
     */
    public function testEcsRamRoleCredential()
    {
        $config     = new Credential\Config([
            'type'     => 'ecs_ram_role',
            'roleName' => 'foo',
        ]);
        $credential = new Credential($config);

        $this->assertEquals('foo', $credential->getRoleName());
        try {
            $credential->getCredential();
            self::fail('Expected the ECS metadata endpoint to be unreachable.');
        } catch (ConnectException $exception) {
            $context = $exception->getHandlerContext();
            // An unavailable endpoint can refuse the connection or time out.
            self::assertContains($context['errno'], [CURLE_COULDNT_CONNECT, CURLE_OPERATION_TIMEOUTED]);
        }
    }

    /**
     * @throws GuzzleException
     * @throws ReflectionException
     */
    public function testRamRoleArnCredential()
    {
        Credentials::cancelMock();
        Credentials::mockResponse(200, [], ['Credentials' => [
            'AccessKeyId' => 'temporary-id',
            'AccessKeySecret' => 'temporary-secret',
            'SecurityToken' => 'temporary-token',
            'Expiration' => '2099-01-01T00:00:00Z',
        ]]);
        $config = new Credential\Config([
            'type'            => 'ram_role_arn',
            'accessKeyId'     => 'fixture-ACCESS_KEY_ID',
            'accessKeySecret' => 'fixture-ACCESS_KEY_SECRET',
            'roleArn'         => 'fixture-ROLE_ARN',
            'roleSessionName' => 'role_session_name',
            'policy'          => '',
        ]);

        $credential = new Credential($config);

        try {
            $result = $credential->getCredential();
        } finally {
            Credentials::cancelMock();
        }
        $this->assertSame('temporary-id', $result->getAccessKeyId());
        $this->assertSame('temporary-secret', $result->getAccessKeySecret());
        $this->assertSame('temporary-token', $result->getSecurityToken());
        $this->assertEquals('ram_role_arn', $result->getType());
    }

    /**
     * @throws GuzzleException
     * @throws ReflectionException
     */
    public function testRsaKeyPairCredential()
    {
        $this->expectException(RuntimeException::class);
        $reg = '/Error refreshing credentials from RsaKeyPair, statusCode: 404/';
        if (method_exists($this, 'expectExceptionMessageMatches')) {
            $this->expectExceptionMessageMatches($reg);
        } elseif (method_exists($this, 'expectExceptionMessageRegExp')) {
            $this->expectExceptionMessageRegExp($reg);
        }
        Credentials::cancelMock();
        Credentials::mockResponse(404, [], []);
        $publicKeyId    = 'fixture-PUBLIC_KEY_ID';
        $privateKeyFile = VirtualRsaKeyPairCredential::privateKeyFileUrl();
        $config         = new Credential\Config([
            'type'           => 'rsa_key_pair',
            'publicKeyId'    => $publicKeyId,
            'privateKeyFile' => $privateKeyFile,
        ]);
        $credential     = new Credential($config);
        // Assert
        try {
            $credential->getCredential();
        } finally {
            Credentials::cancelMock();
        }
    }

    /**
     * @throws GuzzleException
     * @throws ReflectionException
     */
    public function testOIDCRoleArnCredential()
    {
        $this->requireOIDCIntegration();

        Credentials::cancelMock();
        $credential = new Credential();

        $result = $credential->getCredential();
        $this->assertNotNull($result->getAccessKeyId());
        $this->assertNotNull($result->getAccessKeySecret());
        $this->assertNotNull($result->getSecurityToken());
        $this->assertEquals('default', $result->getType());

        $config = new Credential\Config([
            'type'            => 'oidc_role_arn',
            'roleSessionName' => getenv('ALIBABA_CLOUD_ROLE_SESSION_NAME'),
        ]);

        $credential = new Credential($config);

        $result = $credential->getCredential();
        $this->assertNotNull($result->getAccessKeyId());
        $this->assertNotNull($result->getAccessKeySecret());
        $this->assertNotNull($result->getSecurityToken());
        $this->assertEquals('oidc_role_arn', $result->getType());

        $target = getenv('SDK_CI_TARGET_ROLE_ARN');
        $this->assertNotEmpty($target);
        $this->assertNotSame(getenv('ALIBABA_CLOUD_ROLE_ARN'), $target);
        $chained = new Credential(new Credential\Config([
            'type'                  => 'ram_role_arn',
            'accessKeyId'           => $result->getAccessKeyId(),
            'accessKeySecret'       => $result->getAccessKeySecret(),
            'securityToken'         => $result->getSecurityToken(),
            'roleArn'               => $target,
            'roleSessionName'       => getenv('ALIBABA_CLOUD_ROLE_SESSION_NAME') . '-chain',
            'roleSessionExpiration' => 900,
            'externalId'            => 'for-test',
        ]));
        $session = $chained->getCredential();
        $this->assertSame('ram_role_arn', $session->getType());
        $this->assertNotEmpty($session->getAccessKeyId());
        $this->assertNotEmpty($session->getAccessKeySecret());
        $this->assertNotEmpty($session->getSecurityToken());
        $this->assertTrue($session->getAccessKeyId() !== $result->getAccessKeyId());
        $this->assertTrue($session->getSecurityToken() !== $result->getSecurityToken());
    }

    private function requireOIDCIntegration()
    {
        if (getenv('SDK_OIDC_INTEGRATION') !== '1') {
            $this->markTestSkipped('Live OIDC integration is disabled');
        }
        $this->assertNotEmpty(getenv('ALIBABA_CLOUD_ROLE_ARN'));
        $this->assertNotEmpty(getenv('ALIBABA_CLOUD_OIDC_PROVIDER_ARN'));
        $this->assertFileExists(getenv('ALIBABA_CLOUD_OIDC_TOKEN_FILE'));
    }
}
