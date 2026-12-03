<?php
// slug => [platform, nav name, title, description, h1, intro, status, sections[[h2,text]...]]
const STATUS = [
  'free' => 'Free method (public posts)', 'best' => 'Best effort (public posts)',
  'provider' => 'Needs an external provider', 'none' => 'Not supported', 'local' => 'Works on your device', 'vps' => 'Public posts via yt-dlp',
];
const PAGES = [
 'instagram-reels-downloader' => ['instagram','Instagram Reels','Instagram Reels Downloader – YTDown','Download public Instagram Reels as MP4 in the best quality offered. Paste the Reel link, pick a quality and save it. No login, no watermark.','Instagram Reels Downloader','Paste the link of a public Reel and save it as an MP4 with sound. Choose the quality that is offered, or save only the sound as an MP3.','vps',[
  ['How to copy a Reel link','Open the Reel in the Instagram app, tap the paper-plane Share icon, then choose Copy link. On a computer, copy the address from the browser bar.'],
  ['What you get','The original file as Instagram serves it, with no watermark added by us. When a higher quality is available it is offered as an HD option, and there is always an MP3 option for the sound.'],
  ['Links that will not work','Private accounts, deleted Reels and posts that Instagram hides from everyone who is not logged in. If a link fails, check that it opens in a private browser window.']]],
 'instagram-story-downloader' => ['instagram','Instagram Story','Instagram Story Downloader – YTDown','Save public Instagram Stories as video or photo. Paste the Story link, choose a file and download. Public accounts only, while the Story is live.','Instagram Story Downloader','Paste the link of a public Instagram Story to save it as a video or photo. Stories disappear after 24 hours, so save the ones you want before they are gone.','vps',[
  ['How to get the Story link','The simplest link is the account address with the word stories: https://www.instagram.com/stories/USERNAME/ (replace USERNAME with the account name). If you have the link of one Story, paste that instead.'],
  ['What works','Stories of public accounts that are still live. Private accounts never work, and expired Stories are gone for good.'],
  ['Your own Stories','To keep your own Stories forever, turn on Story archive in Instagram settings, or tap More and then Save on a Story.']]],
 'instagram-audio-downloader' => ['instagram','Instagram Audio','Instagram Audio Downloader – YTDown','Save the sound of a public Instagram Reel or video as an MP3 file. Paste the link and download the audio.','Instagram Audio Downloader','Paste a Reel or video link and download its sound as an MP3. Handy for keeping a song, a voice-over or a sound effect to listen to later.','vps',[
  ['How it works','Paste the link, press Download and choose the MP3 audio option. We take the sound track from the post and convert it to a 192 kbps MP3 on our server.'],
  ['Copyright','Music and sounds belong to their creators and rights holders. Save audio for personal listening, or reuse it only with permission.'],
  ['Good to know','The post must have sound. Very long videos can take a little longer to convert. Private posts cannot be used.']]],
 'instagram-video-downloader' => ['instagram','Instagram Video','Instagram Video Downloader – YTDown','Download public Instagram feed videos in the quality offered. Private and login-only content is not supported.','Instagram Video Downloader','Regular feed videos work like Reels. Paste the post link below and choose a quality.','vps',[
  ['Reel or feed video?','Both are handled the same way. Video quality is whatever Instagram publishes, and no resolution is invented.'],
  ['If nothing is found','The post may be private or removed, or Instagram may be limiting requests for a while. Try again later, or save your own uploads from your Instagram account settings.']]],
 'instagram-photo-downloader' => ['instagram','Instagram Photo','Instagram Photo Downloader – YTDown','Download the image of a public Instagram photo post. Carousels may return only the first picture.','Instagram Photo Downloader','Paste a public photo post link to save the picture. For carousel posts the first picture is the most reliable.','vps',[
  ['Photos versus carousels','Single photos work best. Saving every slide of a carousel in full size is not always possible, because Instagram does not always share all slides publicly.'],
  ['Your own photos','To keep full-quality copies of photos you posted, use Instagram\'s Download your information option in Accounts Center.']]],
 'youtube-downloader' => ['youtube','YouTube','YouTube Downloader – YTDown','Why YTDown does not download YouTube videos, and the official ways to watch offline.','YouTube Video Downloader','Downloading from YouTube conflicts with YouTube\'s Terms of Service, so this site does not offer it. Pasting a YouTube link here returns an explanation, not a file.','none',[
  ['Permitted alternatives','YouTube Premium and the YouTube app\'s Download button let you watch offline. Creators can download their own uploads from YouTube Studio. Videos under a Creative Commons licence can be reused under that licence.'],
  ['Why not an API?','The official YouTube Data API returns metadata, not video files.']]],
 'facebook-downloader' => ['facebook','Facebook','Facebook Video Downloader – YTDown','Check a public Facebook video link for a downloadable file. Private groups and login-only videos are not supported.','Facebook Video Downloader','Paste the link of a public Facebook video or Reel. The tool reads what the public page exposes and reports honestly when nothing is available.','best',[
  ['Getting the link','On the video, tap Share, then Copy link. fb.watch short links work too.'],
  ['Limits','Facebook frequently serves login pages to automated requests, so results vary. Private videos and group content are never retrieved.']]],
 'tiktok-downloader' => ['tiktok','TikTok','TikTok Video Downloader – YTDown','Check a public TikTok link. Coverage is limited without an external provider.','TikTok Video Downloader','TikTok rarely exposes video files in public page data, so expect many links to return "unavailable" unless a provider is connected.','best',[
  ['Watermarks','YTDown never adds a watermark. Where the source labels a file as watermarked we skip it, but a watermark already burned into a video cannot be removed.'],['Your own videos','The TikTok app lets you save your own videos from Share, then Save video.'],['Why it can fail','Region limits, private accounts and bot checks all block automated access.']]],
 'x-downloader' => ['twitter','X (Twitter)','X (Twitter) Video Downloader – YTDown','X video downloading needs an external provider. Here is what works and what does not.','X (Twitter) Video Downloader','X does not publish video file links in public pages, and its API is paid. Without a configured provider this tool returns an honest "needs provider" message.','provider',[
  ['Alternatives','Download your own posted videos from your X account data archive (Settings, Your account, Download an archive of your data).']]],
 'pinterest-downloader' => ['pinterest','Pinterest','Pinterest Video Downloader – YTDown','Check a public Pinterest pin for a downloadable video or image.','Pinterest Video Downloader','Paste a public pin link (pinterest.com or pin.it). The tool reads the pin page\'s public metadata.','best',[
  ['What you get','If the pin publishes a video URL, you get it. Otherwise only the public preview image is returned, labelled as a preview.'],['Copyright','Pins usually belong to someone else. Ask the owner before reusing them.']]],
 'reddit-downloader' => ['reddit','Reddit','Reddit Video Downloader – YTDown','Download public Reddit videos and images using Reddit\'s own public post data.','Reddit Video Downloader','Reddit publishes post data openly, so this is the one platform with a free, direct method. Paste a post link.','free',[
  ['No sound on videos','Reddit stores video and audio separately. The file you get is the video track only, because merging needs FFmpeg, which shared hosting normally lacks.'],
  ['Galleries','Multi-image galleries are not supported yet; single videos and single images are.'],['If Reddit blocks the server','Reddit sometimes refuses requests from hosting IP ranges. You will then see an "unavailable" message.']]],
 'whatsapp-status-saver' => ['whatsapp','WhatsApp Status','WhatsApp Status Saver – YTDown','Save a WhatsApp Status photo or video from your own device. Works in your browser; nothing is uploaded.','WhatsApp Status Saver','A website cannot reach WhatsApp\'s private Status cache. What works is choosing the file on your own device and saving it. The file stays on your device.','local',[
  ['Android','Open a file manager, enable hidden files, and look in Android/media/com.whatsapp/WhatsApp/Media/.Statuses (Android 11+ restricts this folder; a file-manager app with access may be needed). Then use the tool above to pick the file and save a copy.'],
  ['iPhone','iOS does not expose WhatsApp Status files. Open the Status, tap and hold the screen recording button in Control Center, or ask the sender to share the original through Chat.'],
  ['Desktop','On WhatsApp Web or Desktop you can download media shared in chats. For Status, use screen recording or ask for the original file.'],
  ['Privacy','The picker uses a local object URL in your browser. No file is sent to our server.']]],
];
const STATIC_PAGES = [
 'about' => ['About YTDown','About YTDown','YTDown is an independent link-based media lookup tool. It is not affiliated with Instagram, YouTube, Facebook, WhatsApp, X, TikTok, Pinterest or Reddit. It shows only the downloads that actually exist for a public link, and explains clearly when none do. Operator details can be added by the site owner in this page.'],
 'contact' => ['Contact – YTDown','Contact us',''],
 'privacy-policy' => ['Privacy Policy – YTDown','Privacy Policy','When you submit a link, it is sent to our server and, depending on configuration, to the source platform or an external provider to look up the media. We do not store links, media or download history. Technical errors are written to a short protected log without full URLs. Rate limiting stores a hashed form of your IP address for up to one hour. We use a session cookie for security (CSRF protection) only; no analytics or advertising cookies are set by default. The WhatsApp Status Saver works entirely in your browser. Contact messages are sent by email to the site operator. Operator contact details: add here.'],
 'terms' => ['Terms of Service – YTDown','Terms of Service','Use this service only for content you own or have permission to download. You are responsible for complying with copyright law and the terms of the source platform. Do not use the service to access private content, bypass restrictions, or overload the service. The service is provided as is, without warranty, and availability depends on third-party platforms.'],
 'disclaimer' => ['Disclaimer – YTDown','Disclaimer','YTDown is independent and not affiliated with or endorsed by Instagram, Meta, YouTube, Google, WhatsApp, X, TikTok, Pinterest or Reddit. All trademarks belong to their owners. Downloaded media remains the property of its creators.'],
];

// slug => [key, name, how to copy the link, limits]  (pages are generated from these)
const EXTRA = [
 'snapchat-downloader' => ['snapchat','Snapchat','Open the public Spotlight video, tap Share, then Copy link.','Only public Spotlight and shared story links can work. Friends-only Snaps and private Stories never will.'],
 'threads-downloader' => ['threads','Threads','Open the post, tap the share icon and choose Copy link.','Only public posts with a video or image are supported.'],
 'vimeo-downloader' => ['vimeo','Vimeo','Open the video, click Share and copy the link, or copy the address bar.','Password-protected, private, or owner-restricted videos are not available.'],
 'dailymotion-downloader' => ['dailymotion','Dailymotion','Open the video and copy the address. dai.ly short links also work.','Region-locked and private videos fail.'],
 'tumblr-downloader' => ['tumblr','Tumblr','Open the post, tap Share and copy the post link.','Only video and photo posts on public blogs are supported.'],
 'linkedin-downloader' => ['linkedin','LinkedIn','Open the post, tap the three dots and choose Copy link to post.','LinkedIn usually wants a login before showing media, so many links will report that login is required.'],
 'twitch-downloader' => ['twitch','Twitch','Open the clip and copy its address (clips.twitch.tv or twitch.tv/.../clip/...).','Clips work best. Live streams and subscriber-only videos do not.'],
 'telegram-downloader' => ['telegram','Telegram','In a public channel, tap a message and choose Copy link (a t.me address).','Private channels and groups are never accessible.'],
 'likee-downloader' => ['likee','Likee','Tap Share on the video and copy the link.','Availability varies by region and by how Likee shows the page to servers.'],
 'vk-downloader' => ['vk','VK','Open the video and copy the page address.','Videos restricted to logged-in members cannot be fetched.'],
 'imgur-downloader' => ['imgur','Imgur','Open the post and copy the address.','Albums return the best option for each item the source exposes.'],
 '9gag-downloader' => ['ninegag','9GAG','Open the post and copy the address.','Only public posts that contain a video or animated image work.'],
 'rumble-downloader' => ['rumble','Rumble','Open the video and copy its page link.','Paid or members-only videos are not available.'],
 'bluesky-downloader' => ['bluesky','Bluesky','Open the post, tap Share, then Copy link to post.','Only public posts with video or images are supported.'],
 'streamable-downloader' => ['streamable','Streamable','Open the clip and copy the link.','Expired or removed clips cannot be fetched.'],
 'soundcloud-downloader' => ['soundcloud','SoundCloud','Open the track, tap Share and copy the link.','This returns audio only, and only where the track is publicly playable. Respect the artist\'s rights before reusing it.'],
 'bilibili-downloader' => ['bilibili','Bilibili','Open the video and copy the link. b23.tv short links work.','Some videos need login or are region-locked, and higher qualities are often separate streams that are not offered.'],
 'odysee-downloader' => ['odysee','Odysee','Open the video and copy the page address.','Only publicly available videos work.'],
];
function all_pages(): array {
  static $all = null;
  if ($all !== null) return $all;
  $all = PAGES;
  foreach (EXTRA as $slug => [$key, $name, $tip, $limit]) {
    $all[$slug] = [$key, $name, "$name Video Downloader – YTDown", "Check a public $name link for a downloadable file. Private and login-only content is not supported.", "$name Video Downloader",
      "Paste a public $name link. YTDown shows only the files the source actually offers, and never adds a watermark.", 'vps',
      [['How to copy the link', $tip], ['What to expect', "You get the real file options for the post, with the quality labels the source provides. Nothing is invented. If $name hides the file from servers you will see a clear message instead."], ['Limits', $limit]]];
  }
  return $all;
}
