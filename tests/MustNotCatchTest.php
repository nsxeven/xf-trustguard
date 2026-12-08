<?php
/**
 * Spec section 6.2 "must not catch" cases (false-positive guards).
 */

namespace NSX\TrustGuard\Tests;

use NSX\TrustGuard\Core\Draft;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Tests\Support\Forum;
use PHPUnit\Framework\TestCase;

class MustNotCatchTest extends TestCase
{
    const MIRRORS = "Version 0.9 is out, changelog in the first post.\n"
        . "https://mega.nz/file/aaa#k1\nhttps://pixeldrain.com/u/bbb\nhttps://gofile.io/d/ccc\n"
        . "https://www.mediafire.com/file/ddd\nhttps://workupload.com/file/eee";

    public static function assertTier0(TestCase $test, $verdict, $label)
    {
        if ($verdict === null) {
            $test->assertNull($verdict);
            return;
        }
        $test->assertSame(0, $verdict->tier, $label . ': ' . MustCatchTest::describe($verdict));
    }

    public function testF1DeveloperPostsMirrors()
    {
        $forum = new Forum();
        $verdict = $forum->reply($forum->trust($forum->veteranWithLinks(1)), self::MIRRORS, 55);
        self::assertTier0($this, $verdict, 'F1');
        $this->assertEqualsWithDelta(0.0, $verdict->itemScore, 0.01);
    }

    public function testF2UploaderRepeatsSameMegaFolder()
    {
        $forum = new Forum();
        $uploader = $forum->trust($forum->veteranWithLinks(2));
        for ($i = 0; $i < 6; $i++) {
            $verdict = $forum->reply($uploader, "Updated, same folder as always\nhttps://mega.nz/folder/XyZ#key", 200 + $i);
            self::assertTier0($this, $verdict, "F2 post $i");
            $forum->advance(600);
        }
    }

    public function testF3RegularUserPostsStoreLink()
    {
        $forum = new Forum();
        self::assertTier0($this, $forum->reply($forum->veteran(3), 'Buy it here https://store.steampowered.com/app/123'), 'F3a');
        self::assertTier0($this, $forum->reply($forum->veteran(4), 'itch page: https://someone.itch.io/game'), 'F3b');
    }

    public function testF4TravellerWithoutLinksIsNotScored()
    {
        $forum = new Forum();
        $userId = $forum->moveToNewNetwork($forum->veteran(5));
        $this->assertNull($forum->reply($userId, 'Posting from my holiday, loving the new chapter!'));
    }

    public function testF5QuotingSpamToWarnOthers()
    {
        $forum = new Forum();
        $forum->reply($forum->hijacked(66), 'Patch https://unknown-host.top/x.exe pass: 1234');
        $spamPostId = $forum->lastPostId;
        $message = "Don't click this, it's malware:\n[QUOTE=\"bad, post: $spamPostId, member: 66\"]Patch https://unknown-host.top/x.exe pass: 1234[/QUOTE]";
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
        self::assertTier0($this, $verdict, 'F7');
    }

    public function testF8DormantUserSaysHello()
    {
        $forum = new Forum();
        $this->assertNull($forum->reply($forum->hijacked(9, 500), "I'm back! Missed this place."));
    }

    public function testF9StaffAreNeverActioned()
    {
        $forum = new Forum(['denyDomains' => 'evil-cdn.example', 'logStaff' => 1]);
        $moderator = $forum->makeStaff($forum->veteran(10));
        $verdict = $forum->reply($moderator, 'Warning: do not download from https://evil-cdn.example/x');
        $this->assertFalse($verdict->enforced);
        $this->assertFalse($verdict->shouldModerate());
    }

    public function testF10DynamicIpAloneDoesNothing()
    {
        $forum = new Forum();
        $userId = $forum->moveToNewNetwork($forum->veteranWithLinks(11));
        self::assertTier0($this, $forum->reply($userId, 'The dev posted the update on https://patreon.com/somedev'), 'F10');
    }

    public function testF11CyrillicBodyTextIsFine()
    {
        $forum = new Forum();
        $message = "Перевод готов, спасибо всем! Скачать: https://mega.nz/file/abc#key";
        $verdict = $forum->reply($forum->veteranWithLinks(12), $message);
        self::assertTier0($this, $verdict, 'F11');
        $this->assertArrayNotHasKey('risky_host', $verdict->result->hits);
        $this->assertArrayNotHasKey('lookalike_domain', $verdict->result->hits);
    }

    public function testF12PasswordHintOnAllowListedHostByTrustedUser()
    {
        $forum = new Forum();
        $dev = $forum->trust($forum->veteranWithLinks(13));
        self::assertTier0($this, $forum->reply($dev, "Archive password: f95zone\nhttps://mega.nz/file/abc#key"), 'F12');
    }

    public function testF13TranslatorPostsPatchInSeveralThreads()
    {
        $forum = new Forum();
        $translator = $forum->trust($forum->veteranWithLinks(14));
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
        $this->assertSame('off', (new Settings(['mode' => 'off']))->mode());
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
                self::assertTier0($this, $verdict, 'own thread');
            }
        }
        $this->assertLessThan($scores['other'], $scores['own']);
    }
}
