<?php

namespace AlibabaCloud\Credentials\Tests\Unit\Signature;

use AlibabaCloud\Credentials\Signature\ShaHmac256WithRsaSignature;
use AlibabaCloud\Credentials\Tests\Unit\Ini\VirtualRsaKeyPairCredential;
use PHPUnit\Framework\TestCase;
use InvalidArgumentException;

/**
 * Class ShaHmac256WithRsaSignatureTest
 *
 * @package AlibabaCloud\Credentials\Tests\Unit\Signature
 */
class ShaHmac256WithRsaSignatureTest extends TestCase
{
    public function testShaHmac256Signature()
    {
        // Setup
        $string         = 'string';
        $privateKeyFile = VirtualRsaKeyPairCredential::privateKeyFileUrl();
        $details = openssl_pkey_get_details(openssl_pkey_get_private(file_get_contents($privateKeyFile)));

        // Test
        $signature = new ShaHmac256WithRsaSignature();

        // Assert
        static::assertInstanceOf(ShaHmac256WithRsaSignature::class, $signature);
        static::assertEquals('SHA256withRSA', $signature->getMethod());
        static::assertEquals('1.0', $signature->getVersion());
        static::assertEquals('PRIVATEKEY', $signature->getType());
        $signed = $signature->sign($string, \file_get_contents($privateKeyFile));
        static::assertSame(1, openssl_verify($string, base64_decode($signed), $details['key'], OPENSSL_ALGO_SHA256));
    }

    /**
     * @expectedException        \InvalidArgumentException
     * @expectedExceptionCode    0
     * @expectedExceptionMessage openssl_sign(): supplied key param cannot be coerced into a private key
     */
    public function testShaHmac256SignatureBadPrivateKey()
    {
        // Setup
        $string         = 'string';
        $privateKeyFile = VirtualRsaKeyPairCredential::badPrivateKey();

        $this->expectException(InvalidArgumentException::class);
        if (method_exists($this, 'expectExceptionMessageMatches')) {
            $this->expectExceptionMessageMatches('/supplied key param cannot be coerced into a private key/i');
        } elseif (method_exists($this, 'expectExceptionMessageRegExp')) {
            $this->expectExceptionMessageRegExp('/supplied key param cannot be coerced into a private key/i');
        }

        // Test
        $signature = new ShaHmac256WithRsaSignature();

        // Assert
        $signature->sign($string, \file_get_contents($privateKeyFile));
    }
}
