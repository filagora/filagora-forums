---
title: Notify followers and send digests
weight: 30
description: Follow threads, deliver updates at once or in a daily or weekly digest, and swap the default emails for your own notifications.
doc_type: how-to
---

You end up with people following threads, and updates reaching them by email, or by your own bell or push notification, at once or in a digest.

## Before you start

- `filagora/filagora-forums` installed.
- Your scheduler running, if you want digests.

## Steps

1. Let a person follow or unfollow a thread:

   ```php
   use Filagora\Forums\Services\Subscriptions;

   app(Subscriptions::class)->subscribe($user, $thread);
   app(Subscriptions::class)->unsubscribe($user, $thread);
   ```

   A thread's author follows it by default, and a reply's author follows it when their preference says so.

2. Tell the package where each person's choices are stored. The delivery choice (instant, daily, weekly or off) and whether posting follows a thread are read from two columns of your user model, named in `subscriptions.user_attributes` in `config/filagora-forums.php`. To read them somewhere else, bind your own `Filagora\Forums\Contracts\SubscriptionPreferences`.

3. Point the emails at your thread page by setting `subscriptions.routes.thread` to the name of your route. It receives the `thread`.

4. Schedule the digests:

   ```php
   Schedule::command('filagora:forums:send-digest daily')->dailyAt('07:00');
   Schedule::command('filagora:forums:send-digest weekly')->weeklyOn(1, '07:00');
   ```

   Add `--dry-run` to see what would be sent without sending anything.

5. To notify some other way, switch the default emails off and listen to the events. Set `subscriptions.mail.enabled` to `false`, then listen:

   ```php
   use Filagora\Forums\Events\SubscribersToNotify;
   use Filagora\Forums\Events\ThreadDigestReady;
   use Illuminate\Support\Facades\Event;

   Event::listen(SubscribersToNotify::class, function (SubscribersToNotify $event) {
       foreach ($event->recipients as $user) {
           // notify $user about $event->post in $event->thread
       }
   });

   Event::listen(ThreadDigestReady::class, function (ThreadDigestReady $event) {
       // $event->user, $event->frequency and $event->items, oldest first
   });
   ```

   `SubscribersToNotify` lists the followers who want updates at once: everyone except the author and anyone whose delivery is a digest or off. Followers who can no longer open the thread, for example after a forum was locked down, are not in it. If you deliver later, check `ForumAccess::canReadThread()` at the moment of delivery.

## Check it worked

Reply to a followed thread as another user. With the default emails on, the follower gets an email. With them off, your `SubscribersToNotify` listener runs. For digests, run `php artisan filagora:forums:send-digest daily --dry-run` and read what it reports.

## Related

- [Post from your own pages](/docs/packages/forums/post-from-your-own-pages/)
- [Forums package reference](/docs/packages/forums/)
