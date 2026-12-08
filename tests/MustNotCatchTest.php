<?php
/**
 * Spec section 6.2 "must not catch" cases (false-positive guards).
 */

namespace NSX\TrustGuard\Tests;

use NSX\TrustGuard\Core\Draft;
use NSX\TrustGuard\Tests\Support\Forum;
use PHPUnit\Framework\TestCase;

class MustNotCatchTest extends TestCase
{
    const MIRRORS = "Version 0.9 is out, changelog in the first post.\n"
        . "https://mega.nz/file/aaa#k1\nhttps://pixeldrain.com/u/bbb\nhttps://gofile.io/d/ccc\n"
        . "https://www.mediafire.com/file/ddd\nhttps://workupload.com/file/eee";

    private function assertTier0($verdict, $label)
    {
        if ($verdict === null) {
            $this->assertNull($verdict);
            return;
        }
        $this->assertSame(0, $verdict->tier, sprintf(
            '%s: tier %d, score %.1f [%s]',
            $label,
            $verdict->tier,
            $verdict->itemScore,
            json_encode($verdict->result->summary())
        ));
    }

    public function testF1DeveloperPostsMirrors()
    {
        $forum = new Forum();
        $dev = $forum->veteranWithLinks(1);
        $dev->isTrusted = true;
        $verdict = $forum->reply($dev, self::MIRRORS, 55);
        $this->assertTier0($verdict, 'F1');
        $this->assertEqualsWithDelta(0.0, $verdict->itemScore, 0.01);
    }

    public function testF2UploaderRepeatsSameMegaFolder()
    {
        $forum = new Forum();
        $uploader = $forum->veteranWithLinks(2);
        $uploader->isTrusted = true;
        for ($i = 0; $i < 6; $i++) {
            $verdict = $forum->reply($uploader, "Updated, same folder as always\nhttps://mega.nz/folder/XyZ#key", 200 + $i);
            $this->assertTier0($verdict, "F2 post $i");
            $forum->advance(600);
        }
    }

    public function testF3RegularUserPostsStoreLink()
    {
        $forum = new Forum();
        $this->assertTier0($forum->reply($forum->veteran(3), 'Buy it here https://store.steampowered.com/app/123'), 'F3a');
        $this->assertTier0($forum->reply($forum->veteran(4), 'itch page: https://someone.itch.io/game'), 'F3b');
    }

    public function testF4TravellerWithoutLinksIsNotScored()
    {
        $forum = new Forum();
        $account = $forum->veteran(5);
        $account->isNewNetwork = true;
        $this->assertNull($forum->reply($account, 'Posting from my holiday, loving the new chapter!'));
    }

    public function testF5QuotingSpamToWarnOthers()
    {
        $forum = new Forum();
        $message = "Don't click this, it's malware:\n[QUOTE=\"bad, post: 9\"]Patch https://unknown-host.top/x.exe pass: 1234[/QUOTE]";
        $this->assertNull($forum->reply($forum->veteran(6), $message));
    }

    public function testF6RecipientsOfSpamAreNotScored()
    {
        $forum = new Forum();
        $spammer = $forum->hijacked(7);
        for ($i = 0; $i < 10; $i++) {
            $forum->startConversation($spammer, 'hi https://bit.ly/zzz', [8]);
        }
        $this->assertArrayNotHasKey(8, $forum->states);
    }

    public function testF7PopularGithubLink()
    {
        $forum = new Forum();
        $verdict = null;
        for ($user = 100; $user < 140; $user++) {
            $verdict = $forum->reply($forum->veteranWithLinks($user), 'Fix is here https://github.com/dev/game/releases/tag/v2');
            $forum->advance(60);
        }
        $this->assertTier0($verdict, 'F7');
    }

    public function testF8DormantUserSaysHello()
    {
        $forum = new Forum();
        $this->assertNull($forum->reply($forum->hijacked(9, 500), "I'm back! Missed this place."));
    }

    public function testF9StaffAreNeverActioned()
    {
        $forum = new Forum(['denyDomains' => 'evil-cdn.example']);
        $moderator = $forum->veteran(10);
        $moderator->isExempt = true;
        $verdict = $forum->reply($moderator, 'Warning: do not download from https://evil-cdn.example/x');
        $this->assertFalse($verdict->enforced);
        $this->assertFalse($verdict->shouldModerate());
    }

    public function testF10DynamicIpAloneDoesNothing()
    {
        $forum = new Forum();
        $account = $forum->veteranWithLinks(11);
        $account->isNewNetwork = true;
        $this->assertTier0($forum->reply($account, 'The dev posted the update on https://patreon.com/somedev'), 'F10');
    }

    public function testF11CyrillicBodyTextIsFine()
    {
        $forum = new Forum();
        $message = "Перевод готов, спасибо всем! Скачать: https://mega.nz/file/abc#key";
        $verdict = $forum->reply($forum->veteranWithLinks(12), $message);
        $this->assertTier0($verdict, 'F11');
        $this->assertArrayNotHasKey('risky_host', $verdict->result->hits);
        $this->assertArrayNotHasKey('lookalike_domain', $verdict->result->hits);
    }

    public function testF12PasswordHintOnAllowListedHostByTrustedUser()
    {
        $forum = new Forum();
        $dev = $forum->veteranWithLinks(13);
        $dev->isTrusted = true;
        $verdict = $forum->reply($dev, "Archive password: f95zone\nhttps://mega.nz/file/abc#key");
        $this->assertTier0($verdict, 'F12');
    }

    public function testF13TranslatorPostsPatchInSeveralThreads()
    {
        $forum = new Forum();
        $translator = $forum->veteranWithLinks(14);
        $translator->isTrusted = true;
        $verdict = null;
        for ($i = 0; $i < 3; $i++) {
            $verdict = $forum->reply($translator, "Translation patch updated\nhttps://translations.example/patch-ru.zip");
            $forum->advance(1200);
        }
        $this->assertLessThanOrEqual(1, $verdict->tier);
    }

    public function testF15ShadowModeNeverActs()
    {
        $forum = new Forum(['mode' => 'shadow']);
        $verdict = $forum->reply($forum->hijacked(15), MustCatchTest::ZIP_POST);
        $this->assertGreaterThanOrEqual(2, $verdict->tier);
        $this->assertFalse($verdict->shouldModerate());
        $this->assertFalse($verdict->wants('hold_links'));
        $this->assertSame(0, $verdict->pending['state']['hold_links_until']);
    }

    public function testOffModeIsHandledByCaller()
    {
        $this->assertSame('off', (new \NSX\TrustGuard\Core\Settings(['mode' => 'off']))->mode());
    }

    public function testReplyInOwnThreadIsDiscounted()
    {
        $scores = [];
        foreach ([true, false] as $own) {
            $forum = new Forum();
            $owner = $forum->veteranWithLinks(16);
            $draft = new Draft();
            $draft->message = "Same link as before, new build is up\nhttps://my-devlog.example/build";
            $draft->containerId = 999;
            $draft->isOwnThread = $own;
            for ($i = 0; $i < 3; $i++) {
                $verdict = $forum->submit($draft, $owner);
                $forum->advance(600);
            }
            $scores[$own ? 'own' : 'other'] = $verdict->itemScore;
            if ($own) {
                $this->assertTier0($verdict, 'own thread');
            }
        }
        $this->assertLessThan($scores['other'], $scores['own']);
    }
}
