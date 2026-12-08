<?php
/**
 * Synthetic forum traffic for the benchmark.
 *
 * Every generator returns a plain array describing one submission:
 *   ['type' => 'reply'|'edit'|'dm', 'message' => string, ...]
 * Text is built from a fixed word list with mt_rand(), so a given seed always
 * produces the same corpus.
 */

namespace NSX\TrustGuard\Bench;

class Corpus
{
    const WORDS = 'the a and to of in is it you that this for on was with game update thanks
        great work love story art please when next version save bug fix android linux
        windows patch scene route ending character dev patreon download mirror link
        working fine crash error after start new load old not sure maybe really nice
        good bad play played playing finally waiting renpy unity mod walkthrough guide
        gallery unlock cheat menu translation english spanish german russian french
        chapter episode part season beta alpha demo release build changelog added fixed
        improved removed music sound voice animation render quality performance option
        settings text typo dialogue choice path relationship points stats inventory
        quest map day night week month year hour minute second first last best worst';

    const ALLOW_HOSTS = [
        ['MEGA', 'https://mega.nz/file/%s#%s'],
        ['PIXELDRAIN', 'https://pixeldrain.com/u/%s'],
        ['GOFILE', 'https://gofile.io/d/%s'],
        ['MEDIAFIRE', 'https://www.mediafire.com/file/%s/game.zip'],
        ['WORKUPLOAD', 'https://workupload.com/file/%s'],
    ];

    private $words;

    public function __construct($seed)
    {
        mt_srand($seed);
        $this->words = preg_split('/\s+/', trim(self::WORDS));
    }

    public function id($length = 8)
    {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $chars[mt_rand(0, 61)];
        }
        return $out;
    }

    public function sentence($min = 4, $max = 16)
    {
        $n = mt_rand($min, $max);
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = $this->words[mt_rand(0, count($this->words) - 1)];
        }
        return ucfirst(implode(' ', $out)) . (mt_rand(0, 4) ? '.' : '?');
    }

    public function paragraph($sentences)
    {
        $out = [];
        for ($i = 0; $i < $sentences; $i++) {
            $out[] = $this->sentence();
        }
        return implode(' ', $out);
    }

    public function mirrorLink(&$label = null)
    {
        $host = self::ALLOW_HOSTS[mt_rand(0, count(self::ALLOW_HOSTS) - 1)];
        $label = $host[0];
        return sprintf($host[1], $this->id(8), $this->id(22));
    }

    // Categories

    /** A normal reply: 1-6 sentences, sometimes a quote, a smilie or an internal link. */
    public function plain()
    {
        $text = $this->paragraph(mt_rand(1, 6));
        $roll = mt_rand(1, 100);
        if ($roll <= 20) {
            $text = '[QUOTE="member' . mt_rand(1, 9999) . ', post: ' . mt_rand(1, 22000000) . ', member: '
                . mt_rand(1, 11000000) . "\"]" . $this->paragraph(mt_rand(1, 3)) . "[/QUOTE]\n" . $text;
        } elseif ($roll <= 30) {
            $text .= "\nSee https://f95zone.to/threads/game." . mt_rand(1000, 250000) . '/page-' . mt_rand(1, 400);
        } elseif ($roll <= 40) {
            $text = '[B]' . $this->sentence(2, 5) . "[/B]\n" . $text . ' :)';
        }
        return ['type' => 'reply', 'message' => $text];
    }

    /** A game release post with 1-3 allow-listed mirrors. */
    public function allowLinks()
    {
        $lines = [
            '[B]' . ucfirst($this->words[mt_rand(0, 60)]) . ' ' . ucfirst($this->words[mt_rand(0, 60)]) . '[/B] v0.' . mt_rand(1, 30) . '.' . mt_rand(0, 9),
            '',
            'Changelog:',
        ];
        for ($i = 0, $n = mt_rand(2, 8); $i < $n; $i++) {
            $lines[] = '- ' . $this->sentence(3, 9);
        }
        $mirrors = [];
        for ($i = 0, $n = mt_rand(1, 3); $i < $n; $i++) {
            $url = $this->mirrorLink($label);
            $mirrors[] = "[URL=$url]{$label}[/URL]";
        }
        $lines[] = '';
        $lines[] = '[B]DOWNLOAD[/B]';
        $lines[] = 'Win/Linux: ' . implode(' - ', $mirrors);
        return ['type' => 'reply', 'message' => implode("\n", $lines)];
    }

    /** Links that should score: unknown hosts, shorteners, raw IPs, look-alikes, defanged. */
    public function suspicious()
    {
        $id = $this->id(6);
        $templates = [
            "New patch, works with latest version\nhttps://$id-files.top/f95_patch.zip\npass: 1234",
            "check this out https://bit.ly/$id it fixes the crash",
            'Direct download http://185.' . mt_rand(1, 250) . '.' . mt_rand(1, 250) . '.' . mt_rand(1, 250) . "/setup.exe",
            "[URL=https://f95z0ne-login.com/verify/$id]https://f95zone.to/login[/URL] please verify your account",
            "Mirror: hxxps://$id-host[.]xyz/crack.rar works 100%",
            "Free keys here https://$id.click/claim and here https://cutt.ly/$id",
            "Updated mod https://www.$id-mods.com/download/mod.apk",
        ];
        return ['type' => 'reply', 'message' => $this->sentence() . "\n" . $templates[mt_rand(0, count($templates) - 1)]];
    }

    /** 25-100 KB of text; with $links, 1-3 mirrors placed inside. */
    public function long($links)
    {
        $target = mt_rand(25, 100) * 1024;
        $parts = [];
        $size = 0;
        while ($size < $target) {
            $p = $this->paragraph(mt_rand(3, 10));
            $parts[] = $p;
            $size += strlen($p) + 2;
        }
        if ($links) {
            for ($i = 0, $n = mt_rand(1, 3); $i < $n; $i++) {
                $url = $this->mirrorLink($label);
                array_splice($parts, mt_rand(0, count($parts)), 0, ["[URL=$url]{$label}[/URL]"]);
            }
        }
        return ['type' => 'reply', 'message' => implode("\n\n", $parts)];
    }

    /** A compilation post with 50-80 links, about 10% on unlisted hosts. */
    public function linkHeavy()
    {
        $lines = ['[B]Collection update[/B]', $this->sentence()];
        for ($i = 0, $n = mt_rand(50, 80); $i < $n; $i++) {
            if (mt_rand(1, 10) === 1) {
                $url = 'https://' . $this->id(5) . '-host.com/f/' . $this->id(10);
                $label = 'OTHER';
            } else {
                $url = $this->mirrorLink($label);
            }
            $lines[] = 'Game ' . ($i + 1) . ": [URL=$url]{$label}[/URL]";
        }
        return ['type' => 'reply', 'message' => implode("\n", $lines)];
    }

    /** Edit that appends 1-2 links to a link-free post of any age. */
    public function editAddsLink()
    {
        $before = $this->paragraph(mt_rand(1, 4));
        $after = $before . "\n\nEdit: ";
        for ($i = 0, $n = mt_rand(1, 2); $i < $n; $i++) {
            $after .= (mt_rand(1, 4) === 1 ? 'https://' . $this->id(6) . '-share.net/f/' . $this->id(8) : $this->mirrorLink()) . ' ';
        }
        return ['type' => 'edit', 'before' => $before, 'message' => trim($after), 'age_days' => mt_rand(0, 900)];
    }

    /** New conversation; 30% carry a link. */
    public function dm($recipients)
    {
        $text = $this->paragraph(mt_rand(1, 4));
        if (mt_rand(1, 10) <= 3) {
            $text .= ' ' . (mt_rand(1, 3) === 1 ? 'https://bit.ly/' . $this->id(6) : $this->mirrorLink());
        }
        return ['type' => 'dm', 'message' => $text, 'recipients' => $recipients];
    }

    /** Reply quoting another member's link post (triggers the quoted-post lookup). */
    public function quoteLink($postId, $authorId, $url)
    {
        $text = '[QUOTE="someone, post: ' . $postId . ', member: ' . $authorId . "\"]Mirror: {$url}[/QUOTE]\n"
            . 'Careful, ' . $this->sentence();
        return ['type' => 'reply', 'message' => $text];
    }
}
