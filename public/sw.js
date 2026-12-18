// Service worker حداقلی: فقط برای قابل نصب بودن (PWA).
// صفحات پنل حاوی اطلاعات مالی و شخصی‌اند و عمداً هیچ‌وقت کش نمی‌شوند؛ همه‌ی درخواست‌ها مستقیم به شبکه می‌روند.
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });
self.addEventListener('fetch', function (e) {
    if (e.request.mode === 'navigate') {
        e.respondWith(fetch(e.request).catch(function () {
            return new Response('<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>آفلاین</title><body style="font-family:sans-serif;text-align:center;padding:3rem;background:#f7f3e8;color:#333"><h2>اتصال اینترنت قطع است</h2><p>پنل دکوتاک برای امنیت اطلاعات، فقط آنلاین کار می‌کند. اتصال را بررسی و دوباره تلاش کنید.</p></body></html>', { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
        }));
    }
});
