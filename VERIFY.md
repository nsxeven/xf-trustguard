# Checks to run on a real XenForo 2.2 and 2.3 install

TrustGuard 0.1.0 was written without access to the XenForo source (it is commercial and no licensed copy was available). The pure scoring code is unit-tested; everything below touches XenForo and must be checked on a licensed **2.2.x** and a **2.3.x** test board before any live use. Each item says what to look for. Items marked *(research)* come from uncertainties flagged in `research/XENFORO_PROTECTIONS.md`; items marked *(review)* were raised in `review/CODE_REVIEW.md` or `review/SECURITY_REVIEW.md`; items marked *(audit)* come from `review/AUDIT_REPORT.md`.

Suggested order: install on a test board with debug mode on, work through sections A to C, then post from a test account in Shadow mode and read the review page, then switch to Live on the test board (reports only, the default) and work through section H, then try each opt-in action once. `docs/preview/` shows what the options and review pages are meant to look like.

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
13. **Data registry** `get()`, `set()`, `delete()` for `nsxTgSecret` and `nsxTgHeightenedSince` (when the High threat level was switched on); `get()` returns null for a missing key. Note whether `get()` costs a query per request. *(review L7)*
14. **Uninstall** drops all five `xf_nsx_tg_*` tables (`user_state`, `counter`, `stat`, `erase`, `event`) and the registry keys, and leaves user group changes under `nsxTgQuarantine` in place.

## B. Where the check runs (most important)

15. **`XF\Service\Thread\Replier`**: `protected function _save()`, protected `$thread` and `$post`, and `$this->post->User` loads the author. *(research: preparer `checkForSpam()` names were confirmed only from bug reports; TrustGuard hooks `_save()` so it runs for every member regardless of message count)*
16. **Every reply path goes through that service**: full editor, quick reply, and the REST API if enabled.
17. **`$post->message_state = 'moderated'` before `parent::_save()`** puts the reply in the approval queue, keeps counters right, and stops alerts for it. Only used when an opt-in action asks for it (approval queue, link hold, rate limit); the default settings never change a post's state.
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
36. **Binary parameters** (8-byte hashes and 8-byte members) bind correctly in `IN (...)` lists, keyset conditions (`counter_hash > ?`) and inserts. *(review S07, audit TG-AUD-07)*
37. **`\XF::logException($e, false, $prefix)`** and **`\XF::logError($message)`** signatures; entries appear under Logs > Server error log. *(review M4)*

## E. Actions

38. **Mailer**: `\XF::app()->mailer()->newMail()->setTo()->setTemplate($name, $params)->queue()` with an `email` template using `<mail:subject>`; `\XF::app()->router('admin')->buildLink('canonical:trustguard')` gives a full admin URL even if `admin.php` was renamed. *(review L8)*
39. **`XF:UserRemember` repository** `clearUserRememberRecords($userId)`.
40. **Ending sessions.** TrustGuard moves `xf_user_profile.password_date` forward with `fastUpdate` and records the time in `contained_at`. Check on both versions that this ends existing sessions. If it does not, replace it with XenForo's own "log out other devices" code path. Until this is confirmed, treat containment as "quarantine group + remember-me cleared" only. The event's `applied` column shows `contain:ok`, `contain:partial` or `contain:failed`. *(review S10)*
41. **`XF:User\UserGroupChange` service** `addUserGroupChange($userId, $key, $groupIds)` and `removeUserGroupChange($userId, $key)`.
42. **`XF:Option` repository** `updateOption($optionId, $value)`, used by the cron to set `nsxTgThreatLevel` from `high` back to `normal`.

## F. ACP page, cron and listener

43. **Admin route** `trustguard` resolves to `NSX\TrustGuard\Admin\Controller\Review`; `admin.php?trustguard/` and `trustguard/clear` work.
44. **Admin navigation** parent `logs` exists in both versions; the entry is hidden without the `nsxTrustGuard` admin permission.
45. **Controller helpers**: `preDispatchController`, `assertAdminPermission`, `filter([...])`, `assertPostOnly`, `assertValidCsrfToken($token)`, `em()->findByIds`, `view`, `redirect`, `buildLink`, `notFound`.
46. **CSRF**: `actionClear()` calls `assertPostOnly()` and then `assertValidCsrfToken($this->filter('_xfToken', 'str'))`. Check the method name and signature on 2.2 and 2.3 (it may be `assertValidCsrfToken($token = null, $validityPeriod = 86400)`), that a POST without `_xfToken` or with a wrong one is refused, and that `<xf:form>` adds the token. *(review S15, audit TG-AUD-05)*
47. **Escaping**: usernames and signal reasons render escaped in the review list and the alert email. *(review S15)*
48. **Template syntax** in `nsx_tg_review_list`: inline `<xf:css>` block, `xf:datalist`/`xf:datarow`/`xf:cell`, `xf:form` inside a cell, `xf:date`, `|number` filter, `link('users/edit', $user)`, `link('trustguard', null, {... 'before': $olderId})` for the keyset Older/Newer links, `phrase('nsx_tg_period_' . $period)` string concatenation, ternaries in `class` attributes, `blockMessage--warning`, `label--green`.
49. **Cron entry** run-rules JSON and static `run()`.
50. **`entity_post_delete`** listener with hint `XF\Entity\User` fires on user deletion; `$entity->getEntityId()` returns the user ID. The listener only inserts into `xf_nsx_tg_erase`; the next cron run removes the user's rows and their ID from shared counters (up to one second per run, the rest next hour). Delete a test user and check both tables after the cron. *(review S07, audit TG-AUD-06)*

## G. Behaviour to confirm by hand

51. A text-only reply costs no extra queries (debug mode query list).
52. A reply with one external link adds about ten queries: registry secret, state read, counter read, change log, IP log, then one transaction after save (counter upsert, `INSERT IGNORE` + `SELECT ... FOR UPDATE` + `UPDATE` of the state row, hourly stat upsert, and the log row when logged); quoted posts add one lookup. A new conversation without links to fewer people than the fan-out count adds two (counter read and upsert) plus the registry read.
53. Shadow mode never changes a post's state, never refuses a conversation and never sends mail.
54. Staff posts are never moderated by TrustGuard.
55. Members see only XenForo's normal approval notice or the neutral conversation message.
56. With the default settings in Live mode no post is moderated, no conversation is refused and nobody is logged out; items scoring 70 or more appear in the report queue and nothing else changes for the member.
57. Setting the threat level to High and waiting past "Switch High back to Normal after" sets it back to Normal and writes a line to the server error log.

## H. Reports and the flag flow

58. **`XF:Report\Creator` service.** `\XF::service('XF:Report\Creator', $contentType, $content)`, `setMessage($text)`, `validate(&$errors)`, `save()`, `sendNotifications()`. Check the constructor arguments and method names on 2.2 and 2.3, whether the service checks the reporter's permission to report (the reporter account may need it), and that a second report on content with an open report is added to that report as a comment instead of creating a new one.
59. **Reporting as the reporter account.** `\XF::asVisitor($user, callable)` exists and makes the report appear from the account named in "Reporter account". Check what moderators see (reporter name, message with line breaks) and that the report triggers the usual moderator notifications.
60. **Report content handlers.** Reports are filed on `XF:Post` (replies and edits; the first post for new threads via `XF:Thread` relation `FirstPost`) and `XF:ConversationMessage` (via `XF:ConversationMaster` relation `FirstMessage` for new conversations). `getEntityContentType()` returns `post` and `conversation_message`. Check that conversation messages can be reported on your board.
61. **`xf_report` columns** `content_user_id`, `content_type`, `content_id`, `report_state` with values `open` and `assigned`, used to skip members who already have an open report. Check whether `content_user_id` is indexed; without an index this lookup scans the report table.
62. **Reporter option validation.** `\XF::em()->findOne('XF:User', ['username' => $name])` finds the account, and a name that does not exist is refused when saving. With reports on, Enforce mode and no reporter account, nothing is reported and the review page and TrustGuard's option pages show a warning.
63. **Report budget and cooldown.** With "Most automatic reports per hour" set to 1, a second qualifying item in the same clock hour is only logged (`report:budget` on the review page) and the review page shows the limit warning. Two items from the same member within 24 hours give one report. The budget is taken with `INSERT IGNORE` of the hour's `reported` row and `UPDATE ... SET hits = hits + 1 WHERE ... AND hits < ?`; send several qualifying items at the same moment (for example with a small script against a test board) and check that no more than the limit are filed and that `rowsAffected()` is 1 or 0 for that UPDATE. *(audit TG-AUD-11)*
64. **Template modification** `nsx_tg_option_warnings` on the admin template `option_list` (`preg_replace` on `/\A/`) with `<xf:callback class="NSX\TrustGuard\Admin\Notice" method="getOptionWarnings" params="{{ [$group.group_id] }}" />`. Check the template name, that `$group` is available there, that XenForo allows a callback method starting with `get`, the callback signature `($contents, array $params, $templater)`, and that the returned HTML is output unescaped. If any of this differs, the warning still shows on the review page.
65. **Degraded-mode counting.** Force an error (for example rename `xf_nsx_tg_counter` on a test board), post a link: the post goes through, the review page and TrustGuard's option pages show the "skipped N checks" warning, and the server error log has one TrustGuard entry for that hour. *(audit TG-AUD-02)*
66. **`INSERT IGNORE ... rowsAffected()`** returns 1 for a new row and 0 for an existing one through XenForo's adapter (used for the once-per-hour log entry), and `UPDATE ... WHERE last_report_at <= ?` reports 1 or 0 affected rows (used for the report and alert cooldowns).
67. **Transactions.** `Service\Checker::commit()` is the only owner: it calls `Data\WriteTransaction::run()`, which runs `beginTransaction()`, the writes (counter upsert, `UserStateStore::applyDelta()` with `SELECT ... FOR UPDATE`, stat upsert, log row) and one `commit()`, or `rollback()` if any write throws. `applyDelta()` refuses to run outside it and never begins or commits; a second `run()` inside the first is refused. The tests cover this against an in-memory adapter only. XenForo's own nesting rules for `XF\Db\AbstractAdapter::beginTransaction()/commit()/rollback()` could not be confirmed from a public source, so check on 2.2 and 2.3: (a) whether a transaction is already open when `commit()` runs after `parent::_save()` (debug-mode query list, or `\XF::db()->inTransaction()` if it exists); if one is, note whether the inner `commit()` is a no-op until the outer one and whether `rollback()` undoes only the inner work or everything; (b) forcing a failure after `applyDelta()` (for example rename `xf_nsx_tg_event` on a test board and post a link above the log threshold) leaves no state, counter or stat change behind and the post still goes through; (c) the state row lock is released at that commit. Two link posts sent at the same moment by one member must both be counted. *(audit TG-AUD-01, TG-AUD-10)*
68. **Keyset paging and capped count** on the review page: Older and Newer links walk the log without gaps or repeats; the counter shows "More than 10,000 events" on a large log. *(audit TG-AUD-09)*
69. **Opt-in actions.** On a test board, set each "from" option in Optional actions to Report or Very high one at a time and check: approval queue, link hold (later link posts held for 24 hours), rate limit (a second link post within 10 minutes held), refused conversation (neutral message), logout and quarantine (needs a quarantine group).

## I. Check scope, the 0-100 score and check strengths

70. **Check strength options.** `nsxTgLinkChecks`, `nsxTgRepeatChecks` and `nsxTgAccountChecks` use `edit_format="callback"` with `NSX\TrustGuard\Option\CheckStrengths::renderOption` and `data_type="array"`. Check that `XF\Option\AbstractOption::getTemplate($template, $option, $htmlParams, $params)` exists on 2.2 and 2.3 and passes `inputName`, `explainHtml`, `hintHtml`, `listedHtml` and `rowClass` to the admin template `nsx_tg_option_checks`; that the submitted `{inputName}[check_id]` array reaches the `checkStrengths` validator; that an empty default (`[]`) shows every check as Medium; and that saving one group's list leaves the other two alone.
71. **Check scope.** With *Check scope* = Links only, a text-only reply, a link-free edit and a link-free conversation to many people add no TrustGuard query at all (debug-mode query list). With All posts and DMs, a text-only reply is scored and a link-free conversation updates the sender's fan-out counter.
72. **0-100 score on the pages.** The review page, the report text ("Score N of 100 (Report)") and the staff email show the same score for the same event, and the level names Watch, Report and Very high are used everywhere instead of tier numbers.
73. **Threat level and lines.** With Low, Normal and High, the first item reported has a score of at least 85, 70 and 55. Saving the Advanced lines out of order is refused.

