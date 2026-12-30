<?php

namespace App\Modules\Cms;

use App\Core\Settings\PlatformSettings;
use App\Models\Cms\CmsPage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * IndexNow (indexnow.org): tells Bing, Yandex, Seznam and Naver right away that website
 * pages changed. Bing's index is also what ChatGPT search and Microsoft Copilot use.
 * (Google does not use IndexNow; it reads the sitemap through Search Console.)
 *
 * Any website edit marks the pages "changed" (CmsCache::flush). The scheduler sends the
 * list at most every 10 minutes (taleem:indexnow), so many edits become one message.
 * Only on the live site (production, https).
 */
class IndexNow
{
    private const KEY = 'seo.indexnow_key';

    private const LAST = 'seo.indexnow_last';

    private const DIRTY = 'seo.indexnow_dirty';

    public const ENDPOINT = 'https://api.indexnow.org/indexnow';

    public function __construct(private PlatformSettings $settings) {}

    /** Public key (not a secret: it is published at keyUrl so engines can check we own the site). */
    public function key(): string
    {
        $key = (string) $this->settings->get(self::KEY, '');
        if (! preg_match('/^[a-f0-9]{32}$/', $key)) {
            $key = Str::lower(bin2hex(random_bytes(16)));
            $this->settings->set(self::KEY, $key);
        }

        return $key;
    }

    public function keyUrl(): string
    {
        return url('/indexnow-key.txt');
    }

    public static function markChanged(): void
    {
        Cache::forever(self::DIRTY, true);
    }

    public function enabled(): bool
    {
        return app()->environment('production') && str_starts_with((string) config('app.url'), 'https://');
    }

    /** True when pages changed, or nothing was ever sent from this address (e.g. after a move). */
    public function due(): bool
    {
        $last = $this->last();

        return Cache::get(self::DIRTY, false) || $last === null || ($last['host'] ?? null) !== parse_url(url('/'), PHP_URL_HOST);
    }

    /** @return array{at: string, ok: bool, status: int|null, count: int, host: string|null, message: string}|null */
    public function last(): ?array
    {
        $last = $this->settings->get(self::LAST);

        return is_array($last) ? $last : null;
    }

    /** @return list<string> */
    public function urls(): array
    {
        return CmsPage::query()->where('status', CmsPage::PUBLISHED)->where('in_sitemap', true)->get(['slug'])
            ->map(fn (CmsPage $p) => $p->url())->push(url('/llms.txt'))->unique()->values()->all();
    }

    /** @return array{at: string, ok: bool, status: int|null, count: int, host: string|null, message: string} */
    public function submit(): array
    {
        $host = (string) parse_url(url('/'), PHP_URL_HOST);
        $urls = $this->urls();
        Cache::forget(self::DIRTY);
        try {
            $res = Http::timeout(10)->acceptJson()->post(self::ENDPOINT, [
                'host' => $host,
                'key' => $this->key(),
                'keyLocation' => $this->keyUrl(),
                'urlList' => $urls,
            ]);
            // 200 = received, 202 = received and the key will be checked shortly.
            $ok = in_array($res->status(), [200, 202], true);
            $message = $ok ? count($urls).' pages sent.' : match ($res->status()) {
                403 => 'Key not accepted yet: '.$this->keyUrl().' must be reachable.',
                422 => 'Some addresses were refused (they must be on '.$host.').',
                429 => 'Too many requests; will try again later.',
                default => 'Search engines answered '.$res->status().'.',
            };
            $status = $res->status();
        } catch (Throwable $e) {
            [$ok, $status, $message] = [false, null, 'Could not reach IndexNow: '.Str::limit($e->getMessage(), 120)];
        }
        if (! $ok) {
            self::markChanged(); // try again next time
        }
        $result = ['at' => now()->toIso8601String(), 'ok' => $ok, 'status' => $status, 'count' => count($urls), 'host' => $host, 'message' => $message];
        $this->settings->set(self::LAST, $result);

        return $result;
    }
}
