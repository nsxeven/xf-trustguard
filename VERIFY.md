# Checks to run on a real XenForo 2.2 and 2.3 install

TrustGuard 0.1.0 was written without access to the XenForo source (it is commercial and no licensed copy was available). The pure scoring code is unit-tested; everything below touches XenForo and must be checked on a licensed **2.2.x** and a **2.3.x** test board before any live use. Each item says what to look for. Items marked *(research)* come from uncertainties flagged in `research/XENFORO_PROTECTIONS.md`; items marked *(review)* were raised in `review/CODE_REVIEW.md` or `review/SECURITY_REVIEW.md`.

Suggested order: install on a test board with debug mode on, work through sections A to C, then post from a test account in Shadow mode and read the review page, then switch to Enforce on the test board and repeat. `docs/preview/` shows what the options and review pages are meant to look like.

## A. Packaging and install

1. **`addon.json` IDs.** `require` `2020070` should be XenForo 2.2.0, and `version_id` `10070` should read as 0.1.0 stable. *(review M6: the earlier `1000010` meant 1.0.0 Alpha 1)*
2. **`_data/*.xml` formats.** Compare each file with one exported by `php cmd.php xf-addon:export` from a real add-on: root element names and attributes (`option_id`, `edit_format`, `data_type`, `advanced`, `validation_class`, `validation_method`, `relation group_id/display_order`, `version_id`, `version_string`). Easiest check: install, then run `xf-addon:export NSX/TrustGuard` and diff.
3. **Option data types.** `unsigned_numeric` accepts decimals such as `0.3` and `1.5` from a spinbox with `step=0.1`; `unsigned_integer`, `boolean`, `string`, `array` behave as expected.
4. **Option edit format params.** Spinbox `min=`/`max=`/`step=` lines, textbox `rows=` turning it into a textarea, radio params `value={{ phrase('...') }}`.
5. **User group pickers.** `edit_format="callback"` with `XF\Option\UserGroup::renderSelectMultiple` (data type `array`, default `[]`) for trusted and exempt groups, and `XF\Option\UserGroup::renderSelect` for the quarantine group. Confirm both class/method names on 2.2 and 2.3; if they differ, use the core option that already renders a user group list as the model.
6. **Validation callbacks.** `NSX\TrustGuard\Option\Validator::<method>(&$value, XF\Entity\Option $option)` is the signature XenForo calls, `return false` plus `$option->error($message, $optionId)` shows the message on the options page, and `\XF::app()->request()->filter('options', 'array')` contains the other values from the same form (used for the tier order and the containment/group check).
7. **Option groups.** Ten groups `nsxTgStatus` … `nsxTgAdvanced` (display order 2010 to 2100) appear together under Setup > Options in order, each with its description phrase.
8. **Phrase names** `option.<id>`, `option_explain.<id>`, `option_group.<id>`, `option_group_description.<id>`, `admin_navigation.<id>`, `admin_permission.<id>`, `cron_entry.<id>` are the names XenForo looks up.
9. **Upload layout.** The zip contains `upload/src/addons/NSX/TrustGuard/...`. XenForo's release builder also writes `hashes.json`; check that installing from the archive works without it.
10. **`Setup`**: `XF\AddOn\AbstractSetup`, the three `StepRunner*Trait`s, and `installStepN()` / `uninstallStepN()` naming.
11. **Schema API** (`XF\Db\Schema\Create`): `addColumn($name, $type, $length)`, `setDefault()`, `autoIncrement()`, `addPrimaryKey()`, `addKey()`; types `float`, `blob`, `binary`, `varbinary`, `tinyint`, `smallint`. Check the tables with `SHOW CREATE TABLE`.
12. **`blob` without a default** on `xf_nsx_tg_event.signals` installs cleanly in strict SQL mode.
13. **Data registry** `get()`, `set()`, `delete()` (including `delete([...])` with an array of keys) for `nsxTgSecret`, `nsxTgPendingErase` and `nsxTgHeightenedSince`; `get()` returns null for a missing key. Note whether `get()` costs a query per request. *(review L7)*
14. **Uninstall** drops all three `xf_nsx_tg_*` tables and the registry keys, and leaves user group changes under `nsxTgQuarantine` in place.

## B. Where the check runs (most important)

15. **`XF\Service\Thread\Replier`**: `protected function _save()`, protected `$thread` and `$post`, and `$this->post->User` loads the author. *(research: preparer `checkForSpam()` names were confirmed only from bug reports; TrustGuard hooks `_save()` so it runs for every member regardless of message count)*
16. **Every reply path goes through that service**: full editor, quick reply, and the REST API if enabled.
17. **`$post->message_state = 'moderated'` before `parent::_save()`** puts the reply in the approval queue, keeps counters right, and stops alerts for it.
18. **`XF\Service\Thread\Creator`**: `_save()`, `$thread`, `$post`, `$this->thread->User`; `discussion_state = 'moderated'` before save gives a normal moderated thread.
19. **`XF\Service\Post\Editor`**: `_save()`, `$post`, `isChanged('message')`, `getExistingValue('message')`, `isFirstPost()`, `$post->Thread`. For a flagged edit TrustGuard opens a transaction, sets the thread (first post) or the post (reply) to moderated, then calls `parent::_save()`. Check that nested transactions work (`beginTransaction()` inside XenForo's own), that `$thread->save(true, false)` is the right call inside a transaction, and that the edited first post never appears in a visible thread. *(review S04)*
20. **`XF\Service\Conversation\Creator`**: `protected function _validate()` returning an error array, protected `$message` (`XF\Entity\ConversationMessage`, text in `message`) and `$recipients` (array of `XF\Entity\User`). If either is missing TrustGuard skips the check and logs "TrustGuard skipped a conversation check ..." once per request; look for that line in the server error log after sending a test conversation. *(review M10)*
21. **`XF\Service\Conversation\Replier`**: `_validate()`, `$conversation`, `$message`.
22. **XenForo 2.3 naming of conversations.** Check whether 2.3 still uses `XF\Service\Conversation\*` (direct messages renamed only in the UI). *(research)*
23. **Refusing a conversation** by adding a phrase to the `_validate()` errors shows the neutral message and creates nothing; a text-only conversation to a moderator is never refused.
24. **Class extensions** and `XFCP_` parent naming; extensions are active after install.
25. **Order relative to XenForo's own spam and flood checks.** TrustGuard only changes `visible` to `moderated`, never the other way.

## C. Data TrustGuard reads

26. **User fields** `user_id`, `is_staff`, `register_date`, `message_count`, `last_activity`, `username`, `user_group_id`, `secondary_group_ids` (array).
27. **Session `previousActivity`.** `\XF::app()->session()->get('previousActivity')` returns the last activity before the current visit. Without it TrustGuard falls back to `xf_user.last_activity`, which may already be recent, and both the dormancy signal and the new-network window (which ends at the previous activity) get weaker. Check this first. *(research, review H1)*
28. **`xf_change_log`** with `content_type = 'user'`, `content_id`, `field`, `edit_date`; whether email and password changes are logged there. *(research names `xf_user_change_log`; check which exists)*
29. **`xf_user_profile.password_date`**: exists, is updated on password change and reset, and `Entity::isValidColumn()` is the right test.
30. **`xf_ip`** columns `user_id`, `ip` (binary), `log_date`, with an index covering `user_id` + `log_date`. Which actions are logged, and the retention: if XenForo prunes IP logs sooner than the dormancy period, long-dormant accounts have no history to compare against. *(review H1)*
31. **`xf_post`** lookup for quote checks: `SELECT post_id, user_id, message FROM xf_post WHERE post_id IN (...)` via `fetchAllKeyed($sql, 'post_id', $params)`. Quotes from XenForo's quote button carry `post: N`; check the BBCode attribute format on both versions. *(review H2/S02)*
32. **`XF\Util\Ip::convertIpStringToBinary()`**, `request()->getIp()`, `->getServer($key)`. *(review: PHP 8.1.34+ `inet_pton` change affects `XF/Util/Ip.php`)*
33. **`\XF::options()->boardUrl`**, `isset(\XF::options()->{$id})`, `\XF::$time`.

## D. Storage calls

34. **DB adapter methods**: `fetchAll`, `fetchAllKeyed`, `fetchRow`, `fetchOne`, `fetchPairs`, `fetchAllColumn`, `insert($table, $row, $replace, $onDuplicate)`, `insertBulk(...)`, `update($table, $values, $where, $params)` (also with an array of params), `delete`, `emptyTable`, `query()->rowsAffected()`, `lastInsertId()`, `beginTransaction()/commit()/rollback()`.
35. **Counter upsert** `hits = IF(first_seen = VALUES(first_seen), GREATEST(hits + 1, VALUES(hits)), VALUES(hits))` placed before the `first_seen` assignment evaluates against the stored row on MySQL and MariaDB. *(review L4)*
36. **Binary parameters** (8-byte hashes, 4-byte members) bind correctly in `IN (...)` lists, `INSTR(members, ?)` and inserts. *(review S07)*
37. **`\XF::logException($e, false, $prefix)`** and **`\XF::logError($message)`** signatures; entries appear under Logs > Server error log. *(review M4)*

## E. Actions

38. **Mailer**: `\XF::app()->mailer()->newMail()->setTo()->setTemplate($name, $params)->queue()` with an `email` template using `<mail:subject>`; `\XF::app()->router('admin')->buildLink('canonical:trustguard')` gives a full admin URL even if `admin.php` was renamed. *(review L8)*
39. **`XF:UserRemember` repository** `clearUserRememberRecords($userId)`.
40. **Ending sessions.** TrustGuard moves `xf_user_profile.password_date` forward with `fastUpdate` and records the time in `contained_at`. Check on both versions that this ends existing sessions. If it does not, replace it with XenForo's own "log out other devices" code path. Until this is confirmed, treat containment as "quarantine group + remember-me cleared" only. The event's `applied` column shows `contain:ok`, `contain:partial` or `contain:failed`. *(review S10)*
41. **`XF:User\UserGroupChange` service** `addUserGroupChange($userId, $key, $groupIds)` and `removeUserGroupChange($userId, $key)`.
42. **`XF:Option` repository** `updateOption($optionId, $value)`, used by the cron to switch Heightened back to Normal.

## F. ACP page, cron and listener

43. **Admin route** `trustguard` resolves to `NSX\TrustGuard\Admin\Controller\Review`; `admin.php?trustguard/` and `trustguard/clear` work.
44. **Admin navigation** parent `logs` exists in both versions; the entry is hidden without the `nsxTrustGuard` admin permission.
45. **Controller helpers**: `preDispatchController`, `assertAdminPermission`, `filterPage`, `filter([...])`, `assertValidPage`, `assertPostOnly`, `em()->findByIds`, `view`, `redirect`, `buildLink`, `notFound`.
46. **CSRF**: a POST to `trustguard/clear` without `_xfToken` is rejected; `<xf:form>` adds the token. *(review S15)*
47. **Escaping**: usernames and signal reasons render escaped in the review list and the alert email. *(review S15)*
48. **Template syntax** in `nsx_tg_review_list`: inline `<xf:css>` block, `xf:datalist`/`xf:datarow`/`xf:cell`, `xf:form` inside a cell, `xf:pagenav` with `params`, `xf:date`, `link('users/edit', $user)`, `phrase('nsx_tg_period_' . $period)` string concatenation, ternaries in `class` attributes, `label--green`.
49. **Cron entry** run-rules JSON and static `run()`.
50. **`entity_post_delete`** listener with hint `XF\Entity\User` fires on user deletion; `$entity->getEntityId()` returns the user ID. *(review S07)*

## G. Behaviour to confirm by hand

51. A text-only reply costs no extra queries (debug mode query list).
52. A reply with one external link adds about seven to nine queries: registry secret, state read, counter read, change log, IP log, then the writes after save; quoted posts add one lookup.
53. Shadow mode never changes a post's state, never refuses a conversation and never sends mail.
54. Staff posts are never moderated by TrustGuard.
55. Members see only XenForo's normal approval notice or the neutral conversation message.
56. Switching the preset to Heightened and waiting past "Switch Heightened off after" sets it back to Normal and writes a line to the server error log.
