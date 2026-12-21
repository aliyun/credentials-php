<?php

namespace AlibabaCloud\Credentials\Tests\Unit\Request;

use AlibabaCloud\Credentials\Request\Request;
use AlibabaCloud\Credentials\Tests\Unit\Ini\VirtualRsaKeyPairCredential;
use PHPUnit\Framework\TestCase;
use InvalidArgumentException;

/**
 * Class RequestTest
 *
 * @package AlibabaCloud\Credentials\Tests\Unit\Request
 */
class RequestTest extends TestCase
{

    public function testCommonOptions()
    {
        $options = Request::commonOptions();
        // Assert
        static::assertFalse($options['http_errors']);
        static::assertEquals(5, $options['connect_timeout']);
        static::assertEquals(5, $options['read_timeout']);
        static::assertTrue(isset($options['headers']['User-Agent']));
    }

    public function testUuid()
    {
        // Assert
        static::assertNotEquals(Request::uuid("test"), Request::uuid("test"));
    }

    public function testSignString()
    {
        $method = 'get';
        $request = [
            'type' => 'access_key',
            'accessKeyId' => 'foo',
            'accessKeySecret' => 'bar',
        ];

        // Assert
        static::assertEquals("get&%2F&accessKeyId%3Dfoo%26accessKeySecret%3Dbar%26type%3Daccess_key", Request::signString($method, $request));
    }

    public function testShaHmac1Signature()
    {
        // Setup
        $string = 'this is a ShaHmac1 test.';
        $accessKeySecret = 'accessKeySecret';
        $expected = 'PEr0Vp78B4Fslzf54dzdXD4Qt3E=';

        // Assert
        static::assertEquals($expected, Request::shaHmac1sign($string, $accessKeySecret));
    }

    public function testShaHmac256Signature()
    {
        // Setup
        $string = 'this is a ShaHmac256 test.';
        $accessKeySecret = 'accessKeySecret';
        $expected = 'v1Kg2HYGWRaLsRu2iXkAZu3R7vDh0txyYHs48HVxkeA=';

        // Assert
        static::assertEquals($expected, Request::shaHmac256sign($string, $accessKeySecret));
    }

    public function testShaHmac256WithRsaSignature()
    {
        // Setup
        $string = 'string';
        $privateKeyFile = VirtualRsaKeyPairCredential::privateKeyFileUrl();
        $details = openssl_pkey_get_details(openssl_pkey_get_private(file_get_contents($privateKeyFile)));

        // Assert
        $signed = Request::shaHmac256WithRsasign($string, \file_get_contents($privateKeyFile));
        static::assertSame(1, openssl_verify($string, base64_decode($signed), $details['key'], OPENSSL_ALGO_SHA256));
    }

    /**
     * @expectedException        \InvalidArgumentException
     * @expectedExceptionCode    0
     * @expectedExceptionMessage openssl_sign(): supplied key param cannot be coerced into a private key
     */
    public function testShaHmac256WithRsaSignatureBadPrivateKey()
    {
        // Setup
        $string = 'string';
        $privateKeyFile = VirtualRsaKeyPairCredential::badPrivateKey();

        $this->expectException(InvalidArgumentException::class);
        if (method_exists($this, 'expectExceptionMessageMatches')) {
            $this->expectExceptionMessageMatches('/supplied key param cannot be coerced into a private key/i');
        } elseif (method_exists($this, 'expectExceptionMessageRegExp')) {
            $this->expectExceptionMessageRegExp('/supplied key param cannot be coerced into a private key/i');
        }

        Request::shaHmac256WithRsasign($string, \file_get_contents($privateKeyFile));
    }
}
