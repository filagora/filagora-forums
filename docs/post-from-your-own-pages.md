---
title: Post from your own pages
weight: 10
description: Start threads, reply and edit posts from your own controllers, with access, approval and duplicate checks applied for you.
doc_type: how-to
---

You end up with pages of your own that start threads, reply to them and edit posts through the `Posting` service, and that handle a refusal cleanly.

## Before you start

- `filagora/filagora-forums` installed, with its migrations run or adopted, and at least one forum.
- A signed-in user. Every method takes the person acting as an `Authenticatable`.

## Steps

1. Resolve the service where you need it, and start a thread:

   ```php
   use Filagora\Forums\Services\Posting;

   $created = app(Posting::class)->startThread($user, $forum, $title, $body);
   ```

   It returns a `CreatedThread` with the `thread`, its first `post`, `requiresApproval` and `duplicate`. Only staff can pass `postAsUnapproved: true` or `lockThread: true`: the options are ignored for anyone else. The thread's author follows it by default, and `subscribeAuthor: false` turns that off.

2. Reply to a thread:

   ```php
   $reply = app(Posting::class)->reply($user, $thread, $body);
   ```

   It returns a `CreatedReply` with the `post`, `requiresApproval` and `duplicate`.

3. Edit a post:

   ```php
   $changed = app(Posting::class)->editPost($user, $post, $body);
   ```

   Staff can edit at any time, and an author can edit their own post within the window set by the `forum_post_edit_window_minutes` setting (30 minutes by default). It returns `false` when the body is identical, because that is not an edit.

4. Catch a refusal. Each method checks the forum's access rules first and throws `PostingNotPermitted`, whose `reason` is a `PostingDenial`:

   ```php
   use Filagora\Forums\Exceptions\PostingNotPermitted;

   try {
       $created = app(Posting::class)->startThread($user, $forum, $title, $body);
   } catch (PostingNotPermitted $e) {
       return back()->withErrors(['body' => __('forums.denied.'.$e->reason->value)]);
   }
   ```

   The reasons are `forum_not_visible`, `thread_not_accessible`, `not_allowed`, `thread_locked`, `thread_not_approved` and `awaiting_first_review`. Write a message for each in your own language files.

5. Tell the author when their post is waiting. If `requiresApproval` is `true`, a moderator has to approve it before others see it. Whether it waits depends on the forum's approval flags, the author's `filagora.forums.bypass_approval` entitlement and your `ContentModerationPolicy`.

## Check it worked

The new thread or reply appears in the forum, and the forum's thread and post counters are right. Post the same body twice within 15 seconds and the second call returns the first with `duplicate` set to `true`, instead of creating another.

## Related

- [Moderate from your own pages](/docs/packages/forums/moderate-from-your-own-pages/)
- [Notify followers and send digests](/docs/packages/forums/notify-followers-and-send-digests/)
- [Forums package reference](/docs/packages/forums/)
