// Network-only: never cache private API responses, messages, credentials or ticket content.
// Background push is intentionally deferred until a configured reviewed transport exists.
self.addEventListener('install',()=>self.skipWaiting());
self.addEventListener('activate',event=>event.waitUntil(self.clients.claim()));
