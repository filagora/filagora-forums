# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [0.6.20] - 2026-12-30

### Changed

- Staff acting as staff can reply to a locked thread; `Posting::reply` still refuses everyone else with `PostingDenial::THREAD_LOCKED`. Staff who have switched their privileges off are refused like members.

## [0.6.19] - 2026-12-29

### Changed

- `posts_author_visible_count_idx` now ends with `thread_id`, so counting a member's visible posts (joined to their threads to keep out the ones the viewer may not see) reads the index alone instead of every one of the member's post rows. On a table larger than the buffer pool that took a 63,000-post member's count from over six seconds to a fifth of a second. The migration skips a site that already widened the index by hand, and on MariaDB and MySQL it swaps the index in one online statement.

## [0.6.18] - 2026-12-29

### Changed

- `ForumSearch::postsAcross()` runs under a time limit of its own, `search.post_time_limit` (3 seconds by default; null or 0 turns it off), and throws `Filagora\Forums\Exceptions\SearchTooBroad` when it runs past it. A FULLTEXT match on a common word must fetch and sort every matching post before the first page: one word matching a third of a million-post forum took over 40 seconds. It is not a hard bound: MariaDB finishes matching the FULLTEXT index before it acts on the limit. Catch the exception and show its message, which asks for another word, a forum or a period. On MariaDB and MySQL only; a lower limit the host already set is kept, and the session's own limit is put back afterwards.

### Fixed

- `ForumAccess::forumScopeFor()` loads the forums' groups with them, instead of one query per forum to check its group is still active.

## [0.6.17] - 2026-12-16

### Added

- `ForumSearch::postsAcross()`: the posts that match, newest first, across every forum the viewer may read or in one forum. The posts are not in the search engine, so it asks the database (MariaDB's FULLTEXT index on the post text, LIKE without one) and pages with next and previous only. It lists only approved posts in approved threads and active forums.

## [0.6.16] - 2026-12-12

### Changed

- The thread index asks for its sort to rank straight after the word match (`sortBeforeRelevance`), so on Meilisearch a newest-first search lists the newest of the matching threads first, not a closer match from years ago. Needs `filagora-search` 0.2.8; the package now conflicts with older versions.

## [0.6.15] - 2026-12-12

### Fixed

- The links to the other pages of a thread search and of a search inside one thread keep the search (`?q=…&sort=…&page=2`). They had been a bare `?page=2`, so the next page was an empty search.

## [0.6.14] - 2026-12-03

### Fixed

- An author can no longer edit a post in a thread a moderator locked, in a read-only forum, or after the post was rejected. Moderators still can.
- An approved post edited by an author who needs approval (the forum asks for it, or the author is held for review) goes back to pending, and so does its thread when it is the first post, so approved text cannot be swapped for something else.
- A forum in a group that is switched off is hidden, and cannot be posted in, for everyone but staff. Before, only the list and search dropped it; a thread or file address still opened.
- Moving or promoting a post moves its attachments with it, and a file is judged by its post's thread, so a file in a post moved to a private thread is no longer served under the old thread's rules.

## [0.6.13] - 2026-12-02

### Fixed

- The mention, new-thread, thread-update and digest emails put thread titles and post text in as plain text, so a Markdown link or image in them no longer appears in the mail.

### Changed

- Requires `filagora/filagora-core` 0.2.8 or later (for `MailText`).

## [0.6.12] - 2026-11-18

### Fixed

- A member given only `view_unapproved` or `bypass_approval` could open, and reply in, staff-only and staff-or-author forums, because either grant counted as staff. `Abilities::staff()` is now just `filagora.forums.moderate` and core's `moderate_frontend`, so `ForumAccess::isStaff()` and `actsAsStaff()` follow it. Approval bypass is unchanged: it checks its own grant.
- In a forum whose posting policy is staff-or-author, `ForumAccess::canReplyToThread()` now lets only staff and the thread's author reply, even where the forum is visible to the member (for example with show-when-empty on).

### Changed

- A host that relied on `view_unapproved` or `bypass_approval` alone making a user staff must now grant a moderation ability too.

## [0.6.11] - 2026-11-15

### Fixed

- Following a thread no longer outlives access to it. A post is announced only to followers who can still open the thread (the instant event and the digest queue both), a digest drops, and marks as sent, items for threads the person can no longer open, and the four queued notifications (`ThreadUpdatedNotification`, `ForumThreadCreatedNotification`, `UserMentionedNotification`, `ThreadDigestNotification`) check again when a worker sends them, so a forum locked down after something was queued stops it being delivered. A host that sends its own bell or push from `SubscribersToNotify` gets the filtered recipients, but should re-check access when it delivers.

### Added

- `ForumAccess::canReadThread()`: whether someone can open a thread right now, ignoring the staff preview switch, for use when delivering something. `canViewForum()` and `canAccessThread()` take an optional `$ignoringPreview`.

## [0.6.10] - 2026-11-14

### Changed

- The licence names Ian Wilson as the copyright holder. No code changes.

## [0.6.9] - 2026-11-13

### Changed

- The README explains the staff-or-author forums and the Show when empty setting that lets a member start their first thread. No code changes.

## [0.6.8] - 2026-11-13

### Changed

- The README's What it provides section has the same sub-sections as every other Filagora package (Overview, Tables, Commands, Events, Access, Using it). No code changes.

## [0.6.7] - 2026-11-13

### Changed

- The README follows the layout shared by every Filagora package (What it provides, Requirements, Install, Configuration, Extending, Testing, Local development, Licence), so the docs page built from it reads the same as the others. No code changes.

## [0.6.6] - 2026-11-13

### Fixed

- A staff-or-author forum with `show_when_empty` on stays visible, and open for a first thread, to every member who has not started a thread in it, rather than only while the forum has no threads from anyone. `ForumAccess` no longer checks whether the forum is empty.

## [0.6.5] - 2026-11-12

### Added

- Core's shared `filagora.moderate_frontend` ability lets a user moderate on the host's own pages and makes them staff, without opening any forum screen. `ForumAccess::canModerate()` accepts it next to `filagora.forums.moderate` (so the moderation services and any policy built on that method do too), `Abilities::staff()` includes it, and the new `Abilities::moderators()` lists both. The forum screens still need `filagora.forums.moderate`.

### Changed

- Requires `filagora-core` 0.2.3 or later, which defines the shared ability.

## [0.6.4] - 2026-11-04

### Added

- **Forum subscriptions.** Table `forum_subscriptions` (a tenth migration; `filagora:adopt` now expects twenty-two tables), model `forum_subscription`, the `ForumSubscriptions` service, the queued `AnnounceThreadToForumSubscribers` job, the `ForumSubscribersToNotify` and `ThreadPromoted` events, and a default mail. The privacy export lists a person's forum subscriptions and erasure removes them.
- A `noindex` flag on forums (column, migration, dashboard toggle and list column): the host sends noindex for the forum and its threads and leaves it out of its sitemap. The schema snapshot now includes the column, so adopting a database that has it works and one without it does not.

## [0.6.3] - 2026-11-04

### Added

- `PostUrlResolver`, a contract for the address of one post on the host's thread page. The dashboard's "Read" action on a post report opens it in a new tab when the host binds one; the default answers nothing and the action still shows the post's text in a modal.
- A forum filter on the dashboard's thread list.

## [0.6.2] - 2026-10-30

### Added

- The dashboard's forums list shows each forum's posting policy, whether it shows when empty, and when it was last changed (each can be hidden from the column menu).

## [0.6.1] - 2026-10-28

### Added

- `ForumSearchCriteria::$matching`, a `MatchingStrategy` (default `All`, unchanged) that `ForumSearch::threads()` passes to the engine. Requires `filagora/filagora-search` `^0.1.1`.

## [0.6.0] - 2026-10-17

### Added

- **Attachments.** Table `post_attachments` (an eighth migration; `filagora:adopt` now expects twenty-one tables and records eight migrations; the site this package was extracted from also has importer columns and composite indexes, which a profile package declares, using core 0.2.2's `drop_indexes`), model `post_attachment`, the `Attachments` service (upload with a per-person hourly limit, inline upload then claim, thumbnails with `intervention/image`, access that follows the post, serving with safe headers and a download count, SVG never shown in the page, `authorizeUsing()` for other packages' files), `AttachmentRefused`, command `filagora:forums:prune-attachments` and the retention rule `forums.orphaned_attachments`. The privacy export lists a person's uploads and erasure removes the ones never used. Requires `filagora/filagora-core` `^0.2.2`.
- **Mentions.** Table `post_mentions` (a seventh migration; `filagora:adopt` now expects twenty tables and records seven migrations), model `post_mention`, the `Mentions` service (extraction that skips code and quoted blocks, the author never told, nobody told twice, only people who can see the thread, and at most `mentions.max_per_post` people ever per post, counted across edits with the post row locked), event `UsersMentioned`, listeners for new, edited, approved and restored posts and approved threads (`mentions.enabled`), and a default email (`UserMentionedNotification`, switchable with `mentions.mail.enabled`, linking through the named route `mentions.routes.thread`). The privacy export includes the posts that mentioned a person and erasure removes those records.
- **Read tracking.** Tables `forum_reads` and `thread_reads` (a sixth migration; `filagora:adopt` now expects nineteen tables and records six migrations), models `forum_read` and `thread_read`, and the `ReadTracking` service: mark a thread read or unread (a hand-made unread flag beats every read time), mark forums or everything visible read, `isUnread()`, `unreadAmong()` for a page of threads, and `unreadThreads()` for a "what's new" list (bounded by `read_tracking.unread_max_lookback_days`; read times are checked with subqueries so any query can be passed in). The person's baseline is read from the user column named by `read_tracking.baseline_attribute`. The privacy export includes a person's read markers and erasure removes them.

## [0.5.0] - 2026-10-16

### Added

- **Search** with `filagora/filagora-search` (suggested, not required): `ThreadSearchIndex` (approved threads in active forums, with the forum name and the text of approved posts copied in, capped by `search.post_text_limit`; the filter fields are a `filters` group for `filagora:search:backfill`), `ForumSearch` (`threads()` with the viewer's visibility as an engine-neutral filter and a stale-hit check, `unapproved()`, `posts()`), `ForumSearchCriteria`, and `ThreadDatabaseSearch`, which answers the same query from the tables (FULLTEXT on MariaDB unless `search.fulltext` is off). Posts and forums keep thread documents current (`SearchRelations`, `SyncForumThreadDocuments`).

## [0.4.0] - 2026-10-15

### Added

- **Polls.** Tables `polls`, `poll_questions`, `poll_options`, `poll_votes` and `poll_vote_answers` (a third migration; `filagora:adopt` now expects fourteen tables and records three migrations), models (`poll`, `poll_question`, `poll_option`, `poll_vote`, `poll_vote_answer` in `filagora-forums.models`), enum `PollStatus` and the `Polls` service: moderators create a poll on a thread (one per thread), replace its questions while nobody has voted, and close or reopen it, each logged on the thread (`poll_created`, `poll_updated`, `poll_closed`, `poll_reopened`) and announced as `ThreadModerated`; people who can see the thread vote once, all questions together, locked once cast; `results()` and `canSeeResults()` (staff, voters, or anyone once closed). Limits: 20 questions, 20 options, prompt 500 and label 255 characters, no repeated option. A refusal is a `PollRefused` with a `PollRefusal` reason.
- **Reactions.** Table `reactions` (a fourth migration; `filagora:adopt` now expects fifteen tables and records four migrations; the site this package was extracted from also has a `legacy_reaction_id` column and unique key, which a profile package declares as an extension), model `reaction`, and the `Reactions` service: `toggle()` adds a reaction to a post the person can see or takes it back (refused for deleted or unapproved posts and unknown kinds), `counts()` and `madeBy()` answer for many posts at once. The kinds are `reactions.types` in the config (`like` by default); the kind is stored as text, so adding one needs no migration.
- **Subscriptions and digests.** Tables `thread_subscriptions` and `thread_subscription_digest_items` (a fifth migration; `filagora:adopt` now expects seventeen tables and records five migrations), models, enum `DeliveryMode`, contract `SubscriptionPreferences` (default `UserAttributePreferences` reads two user columns, configured under `subscriptions.user_attributes`) and the `Subscriptions` service: follow and unfollow, `followedAmong()`, `shouldFollowOnPost()`, `announce()` (a new approved post becomes a `SubscribersToNotify` event for followers who want it at once and a digest-queue row for daily or weekly ones; the author and those who turned updates off get nothing) and `sendDigests()` (one `ThreadDigestReady` event per person with unsent items, then marked sent). A listener follows a thread's author on `ThreadCreated`, follows a reply's author by preference and announces approved replies. Default emails (`ThreadUpdatedNotification`, `ThreadDigestNotification`; links through the named route `subscriptions.routes.thread`) can be switched off with `subscriptions.mail.enabled`. Command `filagora:forums:send-digest {daily|weekly} [--dry-run]`; retention rule `forums.digest_items` (365 days).
- `ForumsDataContributor` also exports a person's poll votes, reactions, subscriptions and digest queue, and erases the subscriptions and digest queue.

## [0.3.2] - 2026-10-14

### Added

- **Privacy contributions**, registered with core's registries, so the compliance package (or any host) can export, erase and prune without forums knowing it: `ForumsDataContributor` (export of a person's threads, posts and the reports they filed; erasure leaves what they wrote, attributed to the anonymised account) and retention rules for the thread and post moderation logs and for dismissed reports (config `retention`: 1095, 1095 and 90 days; zero keeps them). Nothing here needs `filagora-compliance`; without it nothing runs the rules.

## [0.3.1] - 2026-10-14

### Changed

- **`filagora-entitlements` is now optional.** Every access question (the staff abilities, a forum's entitlement keys, an announcement's `entitlement` rule) goes through core's `AccessChecker`; entitlements answers it when installed, a host can bind its own. Gates come from core's `GateAbilities`, the screens use core's `GatedByAbility`, the module now requires only `core`, and `filagora-entitlements` moves from `require` to `suggest`. Without it the access-key form fields are text inputs instead of entitlement pickers, and nothing is declared to the entitlement registry. Behaviour with entitlements installed is unchanged. Requires `filagora/filagora-core` `^0.2.1`.

## [0.3.0] - 2026-10-14

### Added

- **Site announcements.** Tables `site_notifications` and `user_site_notification_dismissals` (a second migration; `filagora:adopt` now expects nine tables and records two migrations), models `SiteNotification` and `UserSiteNotificationDismissal` (`site_notification`, `site_notification_dismissal` in `filagora-forums.models`), enums `AnnouncementStatus`, `AnnouncementAudience` and `AnnouncementSeverity`, services `ActiveAnnouncements` and `AnnouncementDismissals`, and the targeting registry `TargetingRules` with the `TargetingRule` contract and eight rules.
- Filament resource `SiteNotificationResource` (list, create, edit, delete; filters; the rule builder is driven by the registry) behind the new ability `filagora.forums.announcements`, which is not a staff ability.
- Config `filagora-forums.announcements` (`username_attribute`, `timezone_attribute`) and the lang file `announcements.php`.

## [0.2.0] - 2026-10-13

### Changed

- **Renamed to Filagora.** The Composer package is now `filagora/filagora-forums` (it was `zcwilt/forumkit-forums`) and the repository is `github.com/filagora/filagora-forums`. The PHP namespace is `Filagora\Forums\` (was `ForumKit\Forums\`), the config file is `config/filagora-forums.php`, the staff abilities and their default entitlement keys start with `filagora.forums.` (for example `filagora.forums.moderate`), the commands are `filagora:forums:sync-stats` and `filagora:forums:sync-thread-stats`, and the table prefix is `filagora_`. It requires `filagora/filagora-core` `^0.2` and `filagora/filagora-entitlements` `^0.2`. Nothing else changed: moving from 0.1 means renaming those names in your application, its config and its stored keys.


## [0.1.0] - 2026-10-12

First release.

- The seven forum tables (`forum_groups`, `forums`, `threads`, `posts`, `post_reports`, `post_moderation_logs`, `thread_moderation_logs`), matching the shape of the forum they were extracted from index for index, including the generated `threads.last_activity_at` column, the FULLTEXT indexes and the tuned listing indexes.
- Models, enums and a model-resolution helper (`forumkit-forums.models`, overridable under `forumkit.models`).
- A schema snapshot so `forumkit:adopt` can adopt an existing database; a site's extra columns are declared with a core `SchemaExtension`.
- Access rules (`ForumAccess`): who can view a forum, open a thread, post in a forum and reply to a thread, from the forum's visibility and posting policy, the viewer's entitlements, whether they authored in the forum, and the staff concept; which forums a viewer sees in full and in which only their own threads; and query scopes for visible threads and posts.
- Extension points: `PaidAccessCheck` (what "paid" means; the default grants nobody) and `StaffPreview` (lets a frontend switch staff privileges off; the default is always on).
- Three staff abilities, `forumkit.forums.moderate`, `forumkit.forums.view_unapproved` and `forumkit.forums.bypass_approval`, mapped to entitlement keys in `forumkit-forums.gates`; holding any one makes a user staff. The keys, and the keys set on forums, are created as entitlement definitions by `forumkit:entitlements:sync`.
- Forum and thread stats: `ForumStats` keeps each forum's `thread_count`, `post_count` and `last_post_*` right incrementally as threads and posts are created, approved, rejected, moved and deleted (observers on the thread and post models), `ThreadStats` rebuilds a thread's `reply_count` and last-post fields, and `StatsSyncScope` lets a multi-step operation suppress the observers and do one update of its own. The `ForumStatsChanged` event announces which forums' counters changed, so a frontend can drop its caches.
- Commands `forumkit:forums:sync-stats` and `forumkit:forums:sync-thread-stats`, the safety net that rebuilds the counters from the threads and posts.
- Posting: `Posting` is the checked way to start a thread, reply and edit a post. It asks `ForumAccess` first and refuses with `PostingNotPermitted` carrying a `PostingDenial` reason (forum not visible, thread not accessible, not allowed, thread locked, thread not approved, awaiting first review). Creating a thread makes its first post with it; whether a thread or reply waits for a moderator comes from `ApprovalRules` (the author's content always moderated, or the forum asks and the author cannot bypass); slugs are made unique (`hello`, `hello-2`); an identical thread or reply from the same author within 15 seconds is returned instead of created twice; thread and forum counters are kept right.
- Events `ThreadCreated`, `PostCreated` (a reply, or a thread's first post) and `PostEdited` for add-ons (subscriptions, mentions, notifications, attachments).
- Author editing within a window, with an "edited" marker after a grace period, from the settings `forum_post_edit_window_minutes` (30) and `forum_post_edit_grace_period_minutes` (5), declared with the live forum's keys and types. Moderators may edit at any time.
- Extension points `ContentModerationPolicy` (users whose content is always moderated; first post awaiting review) and `PostSignatureResolver` (the signature copied onto new posts). Both default to doing nothing.
- Moderation: `ThreadModeration` (lock, unlock, pin, unpin, move, rename, approve, delete), `PostModeration` (soft delete singly or in batches of up to 200, restore, approve, unapprove, reject, reject permanently) and `PostRelocation` (move and promote posts, singly or in batches, removing a thread the move empties and carrying its logs and reports along). Moderators only (`ModerationNotPermitted`); every action writes the moderation log and re-derives the counters. Events `ThreadModerated`, `PostModerated` and `ThreadDeleted`.
- Reports: `PostReports` reports a post (once per member, visible approved posts only) and resolves all open reports on a post as dismiss, keep, remove or remove thread. Events `PostReported` and `PostReportsResolved`.
- Filament screens: forum groups, forums, threads, posts and post reports; a Moderation queue page and a `ModerationQueueStats` widget; all behind the `forumkit.forums.moderate` ability, with moderation actions going through the services. `ForumVisibility`, `ForumPostingPolicy`, `ContentModerationStatus` and `PostReportStatus` gain `label()` and `options()`.
- Requires core `^0.1` (0.1.3 or later: settings definitions survive request scopes).
