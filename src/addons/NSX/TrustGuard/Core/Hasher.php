<?php
/**
 * Keyed hashing for everything TrustGuard stores.
 *
 * URLs, domains, layouts, recipients and IP prefixes are stored only as
 * truncated HMAC-SHA256 values under a per-install secret, so the tables
 * cannot be reversed with a dictionary of known domains or addresses.
 * The secret is created at install (Setup) and read by Data\Secret.
 */

namespace NSX\TrustGuard\Core;

class Hasher
{
    const LENGTH = 8;

    /** @var string|\Closure */
    private $secret;

    /**
     * @param string|\Closure $secret The secret, or a closure returning it. A
     *                               closure is only called on first use, so
     *                               items that are never scored cost nothing.
     */
    public function __construct($secret)
    {
        $this->secret = $secret;
    }

    /**
     * 8-byte binary hash. $kind keeps different value types apart, so a URL
     * and a domain with the same text never share a hash.
     */
    public function hash($kind, $value)
    {
        return substr(hash_hmac('sha256', $kind . "\0" . $value, $this->secret(), true), 0, self::LENGTH);
    }

    /**
     * Member ID inside counter rows and the country ring (same 8 bytes as
     * hash(); a separate name so the call sites say what the value is for).
     */
    public function memberHash($kind, $value)
    {
        return $this->hash($kind, $value);
    }

    private function secret()
    {
        if ($this->secret instanceof \Closure) {
            $this->secret = call_user_func($this->secret);
        }
        if (!is_string($this->secret) || strlen($this->secret) < 16) {
            throw new \InvalidArgumentException('TrustGuard secret is missing or too short.');
        }
        return $this->secret;
    }
}
