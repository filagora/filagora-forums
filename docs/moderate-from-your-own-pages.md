---
title: Moderate from your own pages
weight: 20
description: Let moderators lock, move, approve and delete threads and posts on your own pages, and react to what they do.
doc_type: how-to
---

You end up with moderation buttons on your own pages that act through the moderation services, so every action is logged, the counters stay right and events fire.

## Before you start

- `filagora/filagora-forums` installed.
- Your moderators hold `filagora.forums.moderate`, or core's `filagora.moderate_frontend`. The second lets someone moderate on your pages without opening the dashboard screens. Anyone else gets `ModerationNotPermitted`.

## Steps

1. Moderate a thread with `ThreadModeration`. Each method takes the moderator, the thread and an optional reason:

   ```php
   use Filagora\Forums\Services\ThreadModeration;

   $moderation = app(ThreadModeration::class);

   $moderation->lock($moderator, $thread, 'Off topic');
   $moderation->pin($moderator, $thread);
   $moderation->move($moderator, $thread, $destinationForum);
   $moderation->rename($moderator, $thread, 'A clearer title');
   $moderation->approve($moderator, $thread);
   $moderation->delete($moderator, $thread, 'Spam'); // permanent
   ```

   `unlock()` and `unpin()` undo the first two.

2. Moderate a post with `PostModeration`:

   ```php
   use Filagora\Forums\Services\PostModeration;

   $moderation = app(PostModeration::class);

   $moderation->delete($moderator, $post, 'Abusive');
   $moderation->restore($moderator, $post);
   $moderation->approve($moderator, $post);
   $moderation->reject($moderator, $post, 'Not suitable');
   ```

   `deleteMany()` takes a list of posts, up to 200 at once. `unapprove()` and `rejectPermanently()` are there too. Move or promote posts with `PostRelocation`.

3. Handle a refusal:

   ```php
   use Filagora\Forums\Exceptions\ModerationNotPermitted;

   try {
       $moderation->lock($moderator, $thread);
   } catch (ModerationNotPermitted) {
       abort(403);
   }
   ```

4. React to what moderators do. Each action dispatches an event, which is where you notify an author or ban someone. `ThreadModerated` and `PostModerated` carry the thread or post, the moderator, the `action` and the `reason`:

   ```php
   use Filagora\Forums\Events\PostModerated;
   use Illuminate\Support\Facades\Event;

   Event::listen(PostModerated::class, function (PostModerated $event) {
       if ($event->action === 'reject_permanently') {
           // tell the author, or review their account
       }
   });
   ```

   A permanent thread delete dispatches `ThreadDeleted` instead.

5. Add an undo yourself if you want one. The package leaves undo to the front end.

## Check it worked

Each action writes a row to the thread or post moderation log, and the forum's counters are re-derived. The moderation queue page in the dashboard shows posts waiting for approval.

## Related

- [Post from your own pages](/docs/packages/forums/post-from-your-own-pages/)
- [Forums package reference](/docs/packages/forums/)
