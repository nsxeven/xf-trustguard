# Checks to run on a real XenForo 2.2 and 2.3 install

TrustGuard 0.1.0 was written without access to the XenForo source (it is commercial and no licensed copy was available). The pure scoring code is unit-tested; everything below touches XenForo and must be checked on a licensed **2.2.x** and a **2.3.x** test board before any live use. Each item says what to look for. Where the research flagged an uncertainty, it is marked *(research)*.

Suggested order: install on a test board with debug mode on, work through sections A to C, then post from a test account in Shadow mode and read the review page, then switch to Enforce on the test board and repeat.

## A. Packaging and install

1. **`addon.json` require IDs.** `2020070` should be XenForo 2.2.0 and `["7.2.0", "PHP 7.2.0+"]` an accepted PHP requirement. *(research: 2.3.0 is `2030070`)*
2. **`_data/*.xml` formats.** Compare each file with one exported by `php cmd.php xf-addon:export` from a real add-on: root element names, attribute names (`option_id`, `edit_format`, `data_type`, `advanced`, `relation group_id/display_order`, `version_id`, `version_string`). Easiest check: install, then run `xf-addon:export NSX/TrustGuard` and diff.
3. **Option data types.** `unsigned_numeric` accepts decimals such as `0.3` and `1.5` from a spinbox with `step=0.1`; `unsigned_integer`, `boolean`, `string` behave as expected.
4. **Option edit format params.** Spinbox `min=`/`max=`/`step=` lines, textbox `rows=` turning it into a textarea, radio params `value={{ phrase('...') }}`.
5. **Option section separators.** Options are numbered in blocks of 100 per section (101, 201, ...). Check whether the options page draws a separator between blocks; if not, the page is still usable but long (106 options).
6. **Option group** `nsxTrustGuard` (`icon`, `display_order`, `advanced`, `debug_only` attributes) appears under Setup > Options.
7. **Phrase names** `option.<id>`, `option_explain.<id>`, `option_group.<id>`, `option_group_description.<id>`, `admin_navigation.<id>`, `admin_permission.<id>`, `cron_entry.<id>` are the names XenForo looks up.
8. **Upload layout.** The zip contains `upload/src/addons/NSX/TrustGuard/...`. XenForo's own release builder also writes `hashes.json`; check that installing from the archive works without it (it should only affect the file health check).
9. **`Setup`**: `XF\AddOn\AbstractSetup`, `StepRunnerInstallTrait`, `StepRunnerUpgradeTrait`, `StepRunnerUninstallTrait`, and `installStepN()` / `uninstallStepN()` method naming. *(research: from the developer tutorial)*
10. **Schema API** (`XF\Db\Schema\Create`): `addColumn($name, $type, $length)`, `setDefault()`, `autoIncrement()` (also makes it the primary key?), `addPrimaryKey()`, `addKey()`. Check that column types `float`, `blob`, `binary`, `varbinary`, `tinyint`, `smallint` are accepted and that integer columns default to unsigned. Check the created tables with `SHOW CREATE TABLE`.
11. **`blob` without a default** on `xf_nsx_tg_event.signals` installs cleanly in strict SQL mode.
12. **Data registry** `\XF::registry()->get()`, `set()`, `delete()` for key `nsxTgSecret`; `get()` returns null for a missing key. Note whether `get()` costs a query per request; if so, consider preloading.
13. **Uninstall** drops all three `xf_nsx_tg_*` tables and the registry key, and leaves user group changes under `nsxTgQuarantine` in place.

## B. Where the check runs (most important)

14. **`XF\Service\Thread\Replier`**: has `protected function _save()`, and protected properties `$thread` and `$post`. *(research: preparer `checkForSpam()` names were confirmed only from bug reports; TrustGuard hooks `_save()` instead so it runs for every member regardless of message count)*
15. **Every reply path goes through that service**: full editor, quick reply, and the REST API if enabled. Check that no path saves posts without the service.
16. **Setting `$post->message_state = 'moderated'` before `parent::_save()`** puts the reply in the approval queue, keeps thread counters right, and stops alerts/notifications for it (check `Replier::sendNotifications()` or its equivalent skips non-visible posts).
17. **`XF\Service\Thread\Creator`**: `_save()`, `$thread`, `$post`; setting `$thread->discussion_state = 'moderated'` before save gives a normal moderated thread (in the approval queue, first post hidden with it).
18. **`XF\Service\Post\Editor`**: `_save()`, `$post`; `$post->isChanged('message')`, `$post->getExistingValue('message')` and `$post->isFirstPost()` work inside `_save()` before the parent call. Changing `message_state` from `visible` to `moderated` during an edit adds an approval queue entry and updates counters. For first posts, saving `$thread` with `discussion_state = 'moderated'` after `parent::_save()` inside the same service call is safe (transactions).
19. **`XF\Service\Conversation\Creator`**: has `protected function _validate()` returning an error array, and protected properties `$message` (an `XF\Entity\ConversationMessage` with the text in `message`) and `$recipients` (array of `XF\Entity\User`, possibly keyed by user ID). If the property names differ, the extension silently scores an empty message with no recipients; fix the two helper methods. *(research: conversation classes need target-version inspection)*
20. **`XF\Service\Conversation\Replier`**: `_validate()`, `$conversation`, `$message`.
21. **XenForo 2.3 naming of conversations.** Check whether 2.3 still uses `XF\Service\Conversation\*` and `XF\Entity\Conversation*` or "direct message" classes. *(research: possible 2.3 renaming)*
22. **Refusing a conversation** by adding a phrase to the `_validate()` errors shows the neutral message to the sender and creates nothing.
23. **Class extension XML** (`class_extensions.xml`) and the `XFCP_` parent naming; extensions are active after install.
24. **Order relative to XenForo's own spam check and flood check.** Confirm TrustGuard's `_save()` code runs after validation and that a moderated result from XenForo's own spam checker is not overridden (TrustGuard only changes `visible` to `moderated`, never the other way).

## C. Data TrustGuard reads

25. **`\XF::visitor()`** fields `user_id`, `is_staff`, `register_date`, `message_count`, `last_activity`, `username`, and `isMemberOf(array $groupIds)`.
26. **Session `previousActivity`.** `\XF::app()->session()->get('previousActivity')` returns the last activity before the current visit. If the key does not exist, TrustGuard falls back to `xf_user.last_activity`, which may already be recent, and the dormancy signal will rarely fire. This needs checking first. *(research: `xf_session_activity` is presence, not login history)*
27. **`xf_change_log`** table with `content_type = 'user'`, `content_id`, `field`, `edit_date`, and whether email changes are logged under field `email`. *(research names it `xf_user_change_log`; XenForo 2 appears to use the generic `xf_change_log`. Check which exists.)* Check whether password changes are logged at all.
28. **`xf_user_profile.password_date`**: does the column exist, is it updated on password change and reset, and is `Entity::isValidColumn()` the right way to test for it.
29. **`xf_ip`** columns `user_id`, `ip` (binary, 4 or 16 bytes), `log_date`, and an index that covers `user_id` + `log_date`. Check which actions are logged (post, login?) and the retention.
30. **`XF\Util\Ip::convertIpStringToBinary()`**, `\XF::app()->request()->getIp()` and `->getServer($key)`.
31. **`\XF::options()->boardUrl`** and `isset(\XF::options()->{$id})` for option access.
32. **`\XF::$time`** as the request time.

## D. Storage calls

33. **DB adapter methods**: `fetchAll($sql, $params)`, `fetchRow`, `fetchOne`, `fetchPairs`, `fetchAllColumn`, `insert($table, $row, $replaceInto, $onDuplicate)`, `insertBulk($table, $rows, $replaceInto, $onDuplicate)`, `update($table, $values, $where, $params)`, `delete($table, $where, $params)`, `query($sql, $params)->rowsAffected()`, `lastInsertId()`. In particular the fourth argument of `insert`/`insertBulk` taking a raw `ON DUPLICATE KEY UPDATE` clause.
34. **`VALUES(col)` in `ON DUPLICATE KEY UPDATE`** works on the target MySQL/MariaDB (deprecated but working on MySQL 8.0.20+).
35. **Binary parameters** (8-byte hashes) bind correctly in `IN (...)` lists and inserts.
36. **`\XF::logException($e, false, $prefix)`** signature, and errors appear under Logs > Server error log.

## E. Actions

37. **Mailer**: `\XF::app()->mailer()->newMail()->setTo()->setTemplate($name, $params)->queue()` with an email template of type `email` using `<mail:subject>`.
38. **`XF:UserRemember` repository** `clearUserRememberRecords($userId)`.
39. **Ending sessions.** Updating `xf_user_profile.password_date` (via `fastUpdate`) logs the user out of existing sessions. If XenForo does not compare it on session load, find the supported way (the "log out other devices" code path) and use that.
40. **`XF:User\UserGroupChange` service** `addUserGroupChange($userId, $key, $groupIds)` and `removeUserGroupChange($userId, $key)`.

## F. ACP page, cron and listener

41. **Admin route** in `routes.xml` (`route_type="admin"`, `route_prefix="trustguard"`, `controller="NSX\TrustGuard:Review"`) resolves to `NSX\TrustGuard\Admin\Controller\Review`; `admin.php?trustguard/` and `admin.php?trustguard/clear` work.
42. **Admin navigation** parent ID `logs` exists in both versions, and the entry is hidden without the `nsxTrustGuard` admin permission.
43. **Controller helpers**: `preDispatchController($action, ParameterBag $params)`, `assertAdminPermission()`, `filterPage()`, `filter()`, `assertValidPage($page, $perPage, $total, $link)`, `assertPostOnly()`, `em()->findByIds()`, `view()`, `redirect()`, `buildLink()`, `notFound()`.
44. **CSRF**: a POST to `trustguard/clear` without `_xfToken` is rejected, and `<xf:form>` adds the token.
45. **Public links from the ACP**: `$this->app()->router('public')->buildLink('canonical:posts', ['post_id' => ...])` and the same for threads.
46. **Template tags** in `nsx_tg_review_list`: `xf:datalist`, `xf:datarow rowtype="header"`, `xf:cell`, `xf:form` inside a cell, `xf:pagenav` with `params`, `xf:date`, `link('users/edit', $user)`, `label--subtle` / `label--green` classes.
47. **Cron entry** format in `cron.xml` (run rules JSON) and `cron_class`/`cron_method` calling a static `run()`.
48. **`entity_post_delete`** listener with hint `XF\Entity\User`: signature `(Entity $entity)`, fires on user deletion, and `$entity->getEntityId()` returns the user ID.

## G. Behaviour to confirm by hand

49. A text-only reply costs no extra queries (debug mode query list).
50. A reply with one external link adds about six queries: state read, counter read, change log, IP log, then the writes after save.
51. Shadow mode never changes a post's state, never refuses a conversation and never sends mail.
52. Staff posts are never moderated by TrustGuard.
53. Members see only XenForo's normal approval notice or the neutral conversation message.
