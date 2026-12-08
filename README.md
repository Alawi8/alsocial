# AlSocial — Social Media Management MVP

## 1. Project Overview

AlSocial is a lightweight social media management platform inspired by Zoho Social.

Its purpose is to allow users to connect their social media accounts, create posts, publish immediately, schedule content, and manage publishing activities from one dashboard.

### Initial Platforms

- Facebook Pages
- LinkedIn Personal Profiles
- LinkedIn Company Pages

The architecture should support adding more platforms in the future.

## 2. Languages

The platform must support two languages:

- Arabic (ar) — Default language.
- English (en).

Requirements:

- Full RTL support for Arabic.
- LTR support for English.
- Translatable interface elements and messages.
- Language switching.

## 3. Core Features

### Dashboard

- Connected social accounts.
- Published posts.
- Scheduled posts.
- Drafts.
- Failed publications.

### Social Account Management

- Connect Facebook and LinkedIn through official OAuth APIs.
- Display connected accounts.
- Disconnect accounts.
- Manage access tokens and expiration.

### Content Composer

- Write post captions.
- Upload images.
- Upload videos where supported.
- Select publishing accounts.
- Preview content.
- Save drafts.
- Publish immediately.
- Schedule publications.

### Publishing Calendar

- Monthly and weekly views.
- Display scheduled and published posts.
- Edit and reschedule posts.
- Filter by social account.

### Publishing Management

- Independent publishing status for each target account.
- Track successful and failed publications.
- Store external post IDs.
- Retry eligible failed operations.
- Maintain publishing history.

### Basic Analytics

Display available official metrics such as:

- Impressions.
- Reach.
- Reactions.
- Comments.
- Shares.

Only retrieve metrics supported by the connected platform and approved API permissions.

## 4. Publishing Logic

1. User creates a post.
2. Selects one or more social accounts.
3. System validates the content for each platform.
4. User publishes immediately or schedules it.
5. System creates an independent publishing job for each account.
6. Laravel Queue processes each job.
7. API responses and publication statuses are saved.

A failure on one platform must not affect successful publications on another.

## 5. Technology Stack

- PHP / Laravel
- Laravel Livewire
- Blade
- Tailwind CSS
- MySQL&#x20;
- Laravel Queues
- Laravel Scheduler
- Laravel HTTP Client

## 6. Suggested Packages

```bash
composer require livewire/livewire
composer require laravel/socialite
composer require spatie/laravel-medialibrary
composer require spatie/laravel-permission
composer require spatie/laravel-activitylog
```

Optional:

- Laravel Horizon for Redis queue monitoring.
- FullCalendar for the publishing calendar.

Use Laravel HTTP Client for direct API integrations.

## 7. Social API Documentation

### Facebook

- [https://developers.facebook.com/docs/graph-api/](https://developers.facebook.com/docs/graph-api/)
- [https://developers.facebook.com/docs/graph-api/reference/page/feed/](https://developers.facebook.com/docs/graph-api/reference/page/feed/)
- [https://developers.facebook.com/docs/facebook-login/](https://developers.facebook.com/docs/facebook-login/)

### LinkedIn

- [https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/posts-api](https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/posts-api)
- [https://learn.microsoft.com/en-us/linkedin/shared/authentication/](https://learn.microsoft.com/en-us/linkedin/shared/authentication/)
- [https://learn.microsoft.com/en-us/linkedin/marketing/community-management/organizations/organization-access-control](https://learn.microsoft.com/en-us/linkedin/marketing/community-management/organizations/organization-access-control)

Use official APIs and respect their permissions and rate limits.

## 8. Basic Database Entities

- Users
- Social Accounts
- Social Account Tokens
- Posts
- Post Media
- Post Targets
- Publishing Logs
- Post Analytics

Each post can target multiple accounts, with an independent publishing status for every target.

## 9. Architecture

Use a simple provider-based integration architecture.

Each social platform must have its own integration service:

- Facebook Provider
- LinkedIn Provider

Both providers must follow a shared publishing interface.

Keep platform-specific API logic separate from the main publishing system.

## 10. MVP Development Scope

Focus only on:

1. Authentication.
2. Social account connections.
3. Content creation.
4. Image and text publishing.
5. Immediate publishing.
6. Scheduled publishing.
7. Publishing calendar.
8. Draft management.
9. Publishing history.
10. Basic analytics.

Do not implement additional social platforms, AI features, social listening, advertising management, or advanced team collaboration in the MVP.

**Development priority:** Build a simple, reliable, bilingual publishing platform with a clean architecture that can grow later.

---

## 11. Running this implementation

The MVP in this repository implements the scope above with Laravel 12, Livewire 4, Tailwind CSS 4 and SQLite (MySQL-ready).

### Requirements

- PHP 8.2+ with `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo`, `gd`, `zip`
- Composer 2
- Node.js 20+ / npm

### First run

```bash
composer install
cp .env.example .env          # Windows: copy .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
npm install && npm run build
```

Start the three processes needed for the full workflow:

```bash
php artisan serve                        # http://localhost:8000
php artisan queue:work                   # publishes each target in its own job
php artisan schedule:work                # dispatches scheduled posts every minute
```

### Windows shortcuts

Two batch files at the project root remove the manual setup:

- **`dev.cmd`** — opens the web server, the queue worker and the scheduler in three windows.
- **`serve.cmd`** — starts only the web server.

Both add `C:\php` to `PATH` for that window when PHP is installed there, so `php` works even if it is not globally available.

> If `php` is not recognised in your own terminal, add the PHP folder to the Windows **user** `PATH` (the installer used here is `C:\php`), then open a **new** terminal before running `php artisan ...`.

### Test login

| Email | Password |
| --- | --- |
| `demo@alsocial.test` | `password` |

The seeder creates the roles and this local account only. **No social accounts, posts or analytics are seeded** — every connected account must come from a real OAuth handshake with Facebook or LinkedIn.

### Real platform connections only

There is no simulation layer. Connecting an account always runs the platform's OAuth flow, and publishing always calls the official API:

- Facebook: `FACEBOOK_CLIENT_ID`, `FACEBOOK_CLIENT_SECRET` (app with `pages_manage_posts`, `pages_read_engagement`, `pages_show_list`)
- LinkedIn: `LINKEDIN_CLIENT_ID`, `LINKEDIN_CLIENT_SECRET` (app with `w_member_social`, `w_organization_social`, `r_organization_social`)

If a provider's credentials are missing, its Connect button shows a configuration warning instead of creating anything.

### Going live with real credentials

The publishing code calls the official Graph API and the LinkedIn Posts API, stores every request/response in `publishing_logs`, and keeps one independent job per target. Three things are needed before it works against the live platforms:

1. **A public HTTPS callback** — Facebook and LinkedIn both reject non-HTTPS redirect URIs in production. Set `APP_URL` to the public URL, then register these exact values in each app dashboard:
   - `https://your-domain/auth/facebook/callback`
   - `https://your-domain/auth/linkedin_personal/callback`
2. **Platform approval**
   - **Facebook**: Business app + Facebook Login + `pages_show_list`, `pages_manage_posts`, `pages_read_engagement`. In Development mode only app admins/testers can connect; public use needs App Review and usually Business Verification.
   - **LinkedIn**: add the *Share on LinkedIn* and *Sign In with LinkedIn using OpenID Connect* products. Company pages additionally require the *Community Management API* product and an approved organization.
3. **A running queue + scheduler** — required for immediate background publishing and for scheduled posts.

Also keep `LINKEDIN_API_VERSION` on a version LinkedIn still supports (`YYYYMM`, retired after roughly a year) and `FACEBOOK_GRAPH_VERSION` on an active Graph version.

**What works today:** text posts, up to 10 images on Facebook / 20 on LinkedIn, one video on Facebook, immediate + scheduled publishing, per-target status/retry, publishing history, and metrics where the granted permissions allow them.

**Known MVP limitations:**

- LinkedIn video is not supported yet and is rejected with a clear validation message.
- Images and video cannot be mixed in one post.
- Access tokens are stored encrypted but not auto-refreshed; reconnect the account when the platform reports an expired token.
- Analytics for LinkedIn cover reactions/comments (the endpoints available without extra analytics approvals); impressions/reach need platform-specific analytics permissions.

### Troubleshooting the OAuth handshake

**`Invalid Scopes: email, pages_manage_posts`** — the app is asking for permissions the Meta app does not expose yet:

- The integration never requests `email` (Socialite's default scope is replaced with `setScopes`), so this part comes from an older build.
- `pages_manage_posts` must be enabled for the app: in the Meta App Dashboard open **Use cases → Manage everything on your Page** (or **Permissions and features → pages_manage_posts → Request**). App admins/testers can then use it without App Review.
- Confirm the redirect URI in **Facebook Login → Settings** equals `APP_URL/auth/facebook/callback` character for character.

**LinkedIn** — Socialite's bundled driver still targets the retired `r_liteprofile`/`v2/me` API, which fails with modern LinkedIn apps. AlSocial therefore implements the LinkedIn OpenID Connect flow directly (`authorization → accessToken → /v2/userinfo`), so only the products *Sign In with LinkedIn using OpenID Connect* and *Share on LinkedIn* are required for profile posting.

### Testing a real publish before App Review

You can validate the publishing pipeline with a token obtained manually from the [Graph API Explorer](https://developers.facebook.com/tools/explorer/):

1. Select your app, request `pages_show_list`, `pages_manage_posts`, `pages_read_engagement`, generate a **Page** access token.
2. Attach it to the workspace:

```bash
php artisan social:link facebook <page-id> "My Page" --token=<page-token> --type=page
```

3. Open `/composer`, select the account and publish — the post is created through the real Graph API and the response is stored in `publishing_logs`.

### YouTube support

YouTube is a first-class provider (`youtube`): video upload through the resumable protocol, deletion, and listing of the channel's existing videos (Shorts are detected from their duration).

Setup:

1. Create a **Google Cloud project** and enable **YouTube Data API v3**.
2. Configure the OAuth consent screen (External) and add your Google account as a **test user**.
3. Create an **OAuth client ID → Web application** with the redirect URI:
   ```
   https://alsocial.test/auth/youtube/callback
   ```
4. Put the credentials in `.env`:
   ```env
   YOUTUBE_CLIENT_ID=...
   YOUTUBE_CLIENT_SECRET=...
   YOUTUBE_REDIRECT_URI="${APP_URL}/auth/youtube/callback"
   ```
5. Connect the channel from `/accounts`, then publish a post with one video attached.

### Instagram settings

Instagram uses **Instagram Login** (Instagram API with Instagram Login), so it has its own keys and does not need a Facebook Page:

```env
INSTAGRAM_ENABLED=true
INSTAGRAM_APP_ID=...
INSTAGRAM_APP_SECRET=...
INSTAGRAM_REDIRECT_URI="${APP_URL}/auth/instagram/callback"
INSTAGRAM_API_VERSION=v23.0
INSTAGRAM_SCOPES=instagram_business_basic,instagram_business_content_publish,instagram_business_manage_insights
```

Requirements:

1. In the Meta app dashboard open **Instagram → API setup with Instagram login** and copy the **Instagram App ID** and **App Secret**.
2. Add the Instagram Business permissions and register the redirect URI above.
3. The account must be **Business/Creator** (no Facebook Page required).
4. Media must be reachable over a public URL (`/storage/...`), because Instagram downloads the image/video itself.
5. Supported: single image, carousel (up to 10 images), and Reels (one video). Text-only posts are rejected.

`php artisan social:urls` prints the exact callback URL and scopes for every platform.

### Threads and Pinterest settings

```env
THREADS_CLIENT_ID=...
THREADS_CLIENT_SECRET=...
THREADS_REDIRECT_URI="${APP_URL}/auth/threads/callback"
THREADS_SCOPES=threads_basic,threads_content_publish,threads_manage_insights

PINTEREST_CLIENT_ID=...
PINTEREST_CLIENT_SECRET=...
PINTEREST_REDIRECT_URI="${APP_URL}/auth/pinterest/callback"
PINTEREST_SCOPES=boards:read,pins:read,pins:write
```

- Threads: text or text + one image; video is rejected for now.
- Pinterest: one image per pin, published to the first board of the connected account (stored in the account meta as `board_id`).

### TikTok settings

TikTok uses **Login Kit** for authorization and the **Content Posting API** for uploads:

```env
TIKTOK_CLIENT_KEY=...
TIKTOK_CLIENT_SECRET=...
TIKTOK_REDIRECT_URI="${APP_URL}/auth/tiktok/callback"
TIKTOK_SCOPES=user.info.basic,video.publish,video.upload
```

Requirements:

1. Create an app on [developers.tiktok.com](https://developers.tiktok.com) and add **Login Kit** + **Content Posting API**.
2. Verify your domain and register the redirect URI above.
3. Request the **Direct Post** audit; until it is approved, posts are limited to the app's test users.
4. Video only (no images/text), one video per post; uploading uses TikTok's chunked upload (5–64 MB chunks).
5. The Content Posting API has **no delete endpoint**, so "delete from platforms" reports a clear message for TikTok targets.


### Analytics scopes per platform

`/analytics` shows seven metrics (impressions, reach, reactions, comments, shares, clicks, video views). Metrics a platform refuses are shown as "unavailable" with the API reason instead of a misleading zero.

| Platform | Scopes to enable | Notes |
|---|---|---|
| Facebook Page | `pages_read_engagement`, `read_insights`, `pages_read_user_content` | `pages_read_engagement` for reactions/comments/shares counts, `read_insights` for post insights. Meta deprecated `post_impressions` / `post_impressions_unique` for many apps, so impressions and reach may stay unavailable. |
| LinkedIn (company) | `r_organization_social` (+ `w_organization_social` to publish) | Uses `organizationalEntityShareStatistics` filtered by share URN. |
| LinkedIn (personal) | `r_member_social` | Member post analytics are partner-gated; without it only likes/comments from `socialActions` may be readable. |
| Instagram | `instagram_business_manage_insights` | Per-media insights (likes, comments, shares, saved). |
| Threads | `threads_manage_insights` | Views, likes, replies, reposts. |
| Pinterest | `pins:read` | Pin analytics are limited to impressions, saves and click-throughs. |
| YouTube | `youtube.readonly` | Add the YouTube Analytics API for watch time and retention. |
| TikTok | — | The Content Posting API exposes no post analytics. |

Reconnect the account after adding a scope, then press "تحديث المقاييس" on the analytics page.

### LinkedIn video

LinkedIn video publishing follows the documented flow: `POST /rest/videos?action=initializeUpload` → chunk `PUT` uploads → `POST /rest/videos?action=finalizeUpload` → poll `GET /rest/videos/{urn}` until `AVAILABLE` → `POST /rest/posts` with `content.media.id`. It requires `w_member_social` and works for both personal profiles and (approved) company pages.

Notes:

- Scopes: `youtube.upload` and `youtube.readonly`.
- Default quota is 10,000 units/day and each upload costs ~1,600 units (≈6 uploads/day).
- While the OAuth app is in *testing*, refresh tokens expire after 7 days; the app requests `access_type=offline` so they are stored.
- YouTube has no text-only posts and no image posts — the composer rejects them with a validation message.

### Importing existing posts

`php artisan posts:import` (or the **Import previous posts** button on `/posts`) pulls what already exists on the platforms:

| Platform | What is imported |
| --- | --- |
| Facebook Page | Last 25 page posts (`id`, `message`, `created_time`, `permalink_url`) |
| LinkedIn company | Last 25 organization posts (requires `r_organization_social`) |
| YouTube | Uploaded videos, flagged as **Short** when ≤ 3 minutes |
| LinkedIn personal | Not exposed by LinkedIn's API — reported as a clear error |

Imported items are stored as published posts with their external id, so deleting them from AlSocial also deletes them from the platform.

### Deleting posts

- **Delete** removes the post from the platform(s) first and then from AlSocial. If a platform refuses, nothing is deleted locally and the API error is shown.
- **Delete from platforms** removes only the remote copies and keeps the local history.
- **Bulk delete** works on the checkboxes in `/posts` and follows the same platform-first order.

The same command works for LinkedIn (`linkedin_personal`, `linkedin_company`) with an access token from the LinkedIn token endpoint.

### Switching to MySQL

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=alsocial
DB_USERNAME=root
DB_PASSWORD=
```

Then run `php artisan migrate --seed` again.

### Tests

```bash
php artisan test
```

The feature suite covers authentication, every authenticated screen, the multi-account publishing flow, scheduled dispatch and the language switch.

### Project structure

```
app/
  Enums/                     SocialProvider, PostStatus, PublishStatus
  Jobs/PublishPostTarget     one queue job per post target (isolated failures)
  Livewire/                  Dashboard, Accounts, Composer, Posts, Calendar, Analytics, Auth
  Services/Publishing/
    Contracts/               PublishingProvider interface
    Providers/               FacebookProvider, LinkedInProvider
    ProviderManager          resolves the provider for an account
    PublishingService        validation, targets, publish/schedule/retry
  Console/Commands/          posts:publish-due (scheduled every minute)
lang/ar, lang/en             interface translations (Arabic is the default)
resources/views/livewire     Blade views with full RTL support
```

Adding a new platform means creating one `PublishingProvider` implementation and registering it in `ProviderManager`; the publishing pipeline stays untouched.

