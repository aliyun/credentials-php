<?php

namespace AlibabaCloud\Credentials\Utils;

/**
 * Credential path codes follow the SDK User-Agent contract.
 *
 * Sources: p caller parameters, e environment variables, j JVM system
 * properties, s SDK profile, c CLI profile, i instance metadata, o OIDC file,
 * k RSA private key file, h HTTP credentials URI, x external process,
 * m mixed material, u unknown.
 * Actions: f instance role, w OIDC exchange, r AssumeRole, l CloudSSO,
 * v OAuth, q RSA session key, g opaque upstream.
 * Types: a AK/SK, t STS, b Bearer, d ID token, y RSA key pair, z unknown.
 *
 * Encoded as comma separated tokens in acquisition order; the last token is
 * the final credential type. An empty value means the provider did not report
 * a path and the SDK must fall back to provider-name inference.
 *
 * @internal This class is intended for internal use within the package.
 */
final class CredentialPath
{
    const SOURCE_PARAMS   = 'p';
    const SOURCE_ENV      = 'e';
    const SOURCE_SYSTEM   = 'j';
    const SOURCE_SDK      = 's';
    const SOURCE_CLI      = 'c';
    const SOURCE_INSTANCE = 'i';
    const SOURCE_OIDC_FILE = 'o';
    const SOURCE_RSA_FILE = 'k';
    const SOURCE_URI      = 'h';
    const SOURCE_EXTERNAL = 'x';
    const SOURCE_MATERIAL = 'm';
    const SOURCE_UNKNOWN  = 'u';

    const ACTION_INSTANCE_ROLE = 'f';
    const ACTION_OIDC          = 'w';
    const ACTION_ASSUME_ROLE   = 'r';
    const ACTION_CLOUD_SSO     = 'l';
    const ACTION_OAUTH         = 'v';
    const ACTION_RSA           = 'q';
    const ACTION_OPAQUE        = 'g';

    const TYPE_AK     = 'a';
    const TYPE_STS    = 't';
    const TYPE_BEARER = 'b';
    const TYPE_ID     = 'd';
    const TYPE_RSA    = 'y';

    /**
     * @param string $token
     * @return bool
     */
    public static function matchedSource($token)
    {
        switch ($token) {
            case 'p':
            case 'e':
            case 'j':
            case 's':
            case 'c':
            case 'i':
            case 'o':
            case 'h':
            case 'x':
            case 'm':
            case 'k':
            case 'u':
                return true;
        }
        return false;
    }

    /**
     * Report where the material fields came from when a provider accepts both
     * explicit parameters and environment fallbacks.
     *
     * @param int $explicit
     * @param int $env
     * @return string
     */
    public static function materialSource($explicit, $env)
    {
        if ($env === 0) {
            return self::SOURCE_PARAMS;
        }
        if ($explicit === 0) {
            return self::SOURCE_ENV;
        }
        return self::SOURCE_MATERIAL;
    }

    /**
     * Count material fields resolved from explicit parameters versus the
     * matching environment variables and return the source code for them.
     *
     * @param array $params
     * @param array $envMap field name => environment variable name
     * @return string
     */
    public static function materialSourceFromParams(array $params, array $envMap)
    {
        $explicit = 0;
        $env = 0;
        foreach ($envMap as $field => $envName) {
            if (isset($params[$field]) && $params[$field] !== null && $params[$field] !== '') {
                $explicit++;
            } elseif (Helper::envNotEmpty($envName)) {
                $env++;
            }
        }
        return self::materialSource($explicit, $env);
    }

    /**
     * Report the final material type this credential snapshot represents.
     *
     * @param string|null $securityToken
     * @return string
     */
    public static function materialType($securityToken)
    {
        if ($securityToken !== null && $securityToken !== '') {
            return self::TYPE_STS;
        }
        return self::TYPE_AK;
    }

    /**
     * Replace the source of an inner path with the outer source, keeping the
     * observed material and actions intact.
     *
     * @param string $path
     * @param string $source
     * @return string
     */
    public static function rewriteSource($path, $source)
    {
        if ($path === null || $path === '') {
            return '';
        }
        $tokens = explode(',', $path);
        if (count($tokens) > 0 && self::matchedSource($tokens[0])) {
            $tokens[0] = $source;
            return implode(',', $tokens);
        }
        return $source . ',' . $path;
    }

    /**
     * Resolve the path for a profile wrapper whose inner provider did not
     * report one.
     *
     * @param string $innerPath
     * @param string $source
     * @param string|null $securityToken
     * @return string
     */
    public static function fromProfile($innerPath, $source, $securityToken)
    {
        if ($innerPath === null || $innerPath === '') {
            return $source . ',' . self::materialType($securityToken);
        }
        if (strpos($innerPath, self::SOURCE_PARAMS . ',') === 0) {
            return $source . substr($innerPath, strlen(self::SOURCE_PARAMS));
        }
        return $innerPath;
    }

    /**
     * Append one action and the final credential type to an already ordered
     * path, preserving duplicates.
     *
     * @param string $path
     * @param string $action
     * @param string $typeCode
     * @return string
     */
    public static function appendAction($path, $action, $typeCode)
    {
        if ($path === null || $path === '') {
            $path = self::SOURCE_UNKNOWN;
        }
        return $path . ',' . $action . ',' . $typeCode;
    }
}
