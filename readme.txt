=== Shepherd's Message ===
Contributors: shepherdsmessage
Tags: church, sermons, transcripts, live streaming, ministry
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.8.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show the sermons your church publishes with Shepherd's Message, transcripts included, on your own WordPress site.

== Description ==

Shepherd's Message is a service that turns a church's sermon recordings into transcripts and a library people can search. If your church uses it, this plugin puts those sermons on your own website, at your own address, in your own theme.

Every sermon gets a real page: the passage it was preached from, the speaker, the recording, and the full transcript. Search engines see a real page too, with the right structured data, so people looking for what your church teaches can find it.

Nothing is copied into your posts or pages. A page is built when someone asks for it, from an answer reused for a few minutes at most, so a correction you make in Shepherd's Message shows up here without a sync or an import.

= What you need =

An account with Shepherd's Message, a paid service that transcribes a church's sermons and publishes them. The plugin is free and works on every plan, but it has nothing to show without an account.

* What the plans are and what they cost: https://www.shepherdsmessage.com/pricing
* Where a church signs up: https://dash.shepherdsmessage.com/sign-up. New accounts are not open yet. Leave your email address there, and we write to you the day they are. If your church already has an account, the plugin works today.

Then a read-only delivery key. An owner of the account creates it in the dashboard, under Settings, Developers, API keys. Copy it right away, because it is shown in full only once. The key can only read what you have already published.

= Privacy =

The recording, the video, the transcript and the video player come from Shepherd's Message. A live stream reaches a visitor through Cloudflare Stream, which Shepherd's Message uses to carry live video. The plugin loads nothing from anywhere else, and neither it nor the player sets a cookie. What a visitor types in the archive's search box goes to Shepherd's Message, which uses an AI service to answer it. "External services" says more.

== External services ==

This plugin shows sermons that live in Shepherd's Message, so it cannot work without connecting to it. The one other company involved is Cloudflare, which carries a live stream to a visitor's browser and runs the AI service that a search uses. Both are described here.

= Shepherd's Message =

Shepherd's Message holds your church's sermons, transcripts, and recordings. The plugin asks it for them so it can build your sermon pages.

* When: your web server asks whenever someone opens your sermon archive, a sermon page, a page with one of the plugin's shortcodes, or the plugin's settings screen, unless the answer is already in the plugin's few-minute cache. A search is never cached, so each one is asked for.
* What is sent: your read-only delivery key, what is wanted (your church's name, its speakers and series, a page of sermons, one sermon, or whether you are live), and the plugin's name and version. As with every request WordPress makes, it also names your site's address and its WordPress version. All of it goes to the delivery URL you enter in the settings, which is https://cdn.shepherdsmessage.com.
* Searches: when a visitor searches your archive, or chooses a speaker or a series, your web server sends what they typed or chose to the same address. The request comes from your server, so it does not carry the visitor's IP address or browser description. To find sermons that match by meaning, Shepherd's Message sends the words to Cloudflare's AI service (below). It counts searches, and keeps the words in its request logs for 7 days.
* Recordings: a sermon page's audio player loads the recording from Shepherd's Message, at the address of your library, or at your own media domain if you have one there. A visitor's browser loads the start of it when the page opens, to show how long it is, and the rest when they press play.
* Video and live: when a sermon has a video, or your church is live, a visitor's browser loads Shepherd's Message's video player, the script its embed widget uses, from your delivery URL. The plugin loads it only from an address at shepherdsmessage.com, never from anywhere else. The player then asks Shepherd's Message for the video's links, or whether the service is still live, and loads the video and its captions from it directly. A live stream comes through Cloudflare Stream (below). Your read-only delivery key is in the page for that. The plugin's own copy of hls.js, which plays them, is loaded from your site once a player comes near the screen. An iPhone plays a sermon's video by itself and does not load it.
* Counts: when a visitor opens a sermon page, or starts its audio or its video, their browser tells Shepherd's Message, so your church's figures include your own site. Opening the page counts a visit. The first time the audio or the video starts counts a play, one for each time the page is viewed. These requests carry your read-only delivery key and which sermon it is. They send no name or account, only that a visit or a play happened and, for a video, how long it took to start, how long it paused to load, how long it was watched, and whether it failed to play. As with any request, Shepherd's Message receives the visitor's IP address and browser description. It uses them to count a visit once, and keeps them in its request logs for 7 days.
* Service: https://www.shepherdsmessage.com
* Privacy policy: https://www.shepherdsmessage.com/legal/privacy
* Terms of service: https://www.shepherdsmessage.com/legal. The full terms will be there before any church is asked to pay. Until then, that page lists the commitments they are drafted from.

= Cloudflare =

Shepherd's Message uses two Cloudflare services for what this plugin shows: Cloudflare Stream for live video, and Workers AI for searches.

* Live video, when: while your church is live, in the browser of a visitor who has a page open that shows the stream. For as long as they leave the page open after the service, it goes on asking Cloudflare, or Shepherd's Message, whether the stream is back.
* Live video, what is sent: the visitor's browser asks Cloudflare for the stream, at an address ending in cloudflarestream.com, with a link Shepherd's Message signed for it. It sends nothing else about the visitor, beyond what any request for a video carries.
* Searches: Shepherd's Message sends Workers AI the words a visitor typed, and nothing about the visitor. Neither your site nor the visitor's browser contacts it.
* Terms: https://www.cloudflare.com/website-terms/
* Privacy policy: https://www.cloudflare.com/privacypolicy/

== Installation ==

1. Install and activate the plugin.
2. Go to Settings, then Shepherd's Message.
3. Paste your delivery URL and your key, both from your Shepherd's Message dashboard under Settings, Developers, and choose where your sermons should live on this site.
4. Save. The page it names is your sermon archive.

== Frequently Asked Questions ==

= Do I need an account? =

Yes. Shepherd's Message is a paid service, and the plugin has nothing to show without it. The plans are at https://www.shepherdsmessage.com/pricing, and a church signs up at https://dash.shepherdsmessage.com/sign-up. New accounts are not open yet: leave your email address there to hear when they are. The plugin itself is free.

= Do I have to move my website? =

No. This adds pages to the site you already have.

= Will it slow my site down? =

What a page needs is kept for a few minutes, so a busy page is not asking Shepherd's Message every time. A search is asked for each time.

= Can I put sermons inside a page I already have? =

Yes. Use the shortcode `[shepherds_message_sermons limit="5"]` to list recent sermons anywhere.

= Can visitors search my sermons? =

Yes. Your sermon archive has a search box, with lists of speakers and of series to choose from once you have more than one. It is the same search your Shepherd's Message library has. When someone searches for something about self-harm, the page names the crisis line for your church's country, where we have one.

= Can I show my live service on my own page? =

Yes, on a plan with live streaming. Your sermon archive and sermon pages show the stream whenever your church is live, and `[shepherds_message_live]` puts it anywhere else. It plays in the same player as your Shepherd's Message library: it picks up by itself after a dropped stream, lets a visitor go back to what they missed, and says when the service has ended. If your site caches pages, a page cached before a service starts will not show it until that cache clears.

== Credits ==

This plugin includes hls.js 1.7.5 in `js/hls.js`: the release's own minified build, `dist/hls.min.js`, unchanged below a notice at the top. It plays a live stream and a sermon's video; an iPhone plays a sermon's video by itself. hls.js is released under the Apache License 2.0, and its license is in `js/hls-license.txt`. Its source is at https://github.com/video-dev/hls.js/tree/v1.7.5

== Changelog ==

= 0.8.1 =
* The first version on WordPress.org.
* Your sermon archive and a page for each sermon, in your site's own theme: the recording, the video, the passage, the summary your church published, and the full transcript.
* Visitors can search the archive, and narrow it to a speaker or a series.
* Your live service, whenever your church is live.
* Shortcodes for your latest sermons and for the live service, to use on any page.
