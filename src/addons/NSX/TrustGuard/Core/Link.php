<?php
/**
 * One external link found in a message, after normalisation.
 *
 * Created by LinkExtractor; read by the signals. Holds no user text beyond
 * the URL itself, and the URL is only ever stored hashed.
 */

namespace NSX\TrustGuard\Core;

class Link
{
    /** @var string Scheme-less normalised URL used for repeat detection. */
    public $url;

    /** @var string Lowercase ASCII host ("xn--" form for Unicode hosts). */
    public $host;

    /** @var string Registrable domain (example.co.uk), or the IP for raw-IP hosts. */
    public $domain;

    /** @var string Lowercase file extension of the path, or ''. */
    public $extension = '';

    public $isRawIp = false;
    public $isPunycode = false;

    /** @var bool Written without a scheme or path ("evil.top"). */
    public $isBare = false;

    /** @var bool Userinfo ("user@host") or invisible characters inside the URL. */
    public $isObfuscated = false;

    /** @var bool Zero-width or bidi characters were found inside the URL. */
    public $hasInvisible = false;

    /** @var bool Anchor text names a different domain from the real target. */
    public $anchorMismatch = false;

    public function __construct($url, $host, $domain)
    {
        $this->url = $url;
        $this->host = $host;
        $this->domain = $domain;
    }
}
