<?php

namespace AlibabaCloud\Credentials;

use AlibabaCloud\Credentials\Credential\CredentialModel;
use AlibabaCloud\Credentials\Providers\CredentialsProvider;

/**
 * @internal This class is intended for internal use within the package. 
 * Class CredentialsProviderWrap
 * 
 * @package AlibabaCloud\Credentials
 */
class CredentialsProviderWrap implements CredentialsInterface
{
    /**
     * @var string
     */
    private $typeName;

    /**
     * @var CredentialsProvider
     */
    private $credentialsProvider;

    /**
     * Path reported by the latest acquisition, read by SDK User-Agent
     * assembly so no extra acquisition is triggered.
     *
     * @var string|null
     */
    private $lastCredentialPath;

    /**
     * CLIProfileCredentialsProvider constructor.
     *
     * @param string $typeName
     * @param CredentialsProvider $credentialsProvider
     */
    public function __construct($typeName, $credentialsProvider)
    {
        $this->typeName = $typeName;
        $this->credentialsProvider = $credentialsProvider;
    }

    /**
     * @inheritDoc
     */
    public function getCredential()
    {
        $credentials = $this->credentialsProvider->getCredentials();
        $this->lastCredentialPath = $credentials->getCredentialPath();
        $model = new CredentialModel([
            'accessKeyId' => $credentials->getAccessKeyId(),
            'accessKeySecret' => $credentials->getAccessKeySecret(),
            'securityToken' => $credentials->getSecurityToken(),
            'type' => $this->typeName,
            'providerName' => $credentials->getProviderName(),
        ]);
        if ($this->lastCredentialPath !== null && $this->lastCredentialPath !== '') {
            $model->credentialPath = $this->lastCredentialPath;
        }
        return $model;
    }

    /**
     * Return the path observed for the latest acquisition. It is read by SDK
     * user-agent assembly after signing so no extra acquisition is triggered.
     * Older SDKs ignore it.
     *
     * @return string|null
     */
    public function getCredentialPath()
    {
        if ($this->lastCredentialPath === null || $this->lastCredentialPath === '') {
            return null;
        }
        return $this->lastCredentialPath;
    }

    /**
     * @param string $name
     * @param array  $arguments
     *
     * @return mixed
     */
    public function __call($name, $arguments)
    {
        return $this->credentialsProvider->$name($arguments);
    }

    public function __toString()
    {
        return "credentialsProviderWrap#$this->typeName";
    }

    /**
     * @return ShaHmac1Signature
     */
    public function getSignature()
    {
        return null;
    }
}