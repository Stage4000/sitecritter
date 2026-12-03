# Support links on a host page

After installing the existing Support embed script for a site, additional page
links can open its existing support dialog. This works for marked links added
later by a page router or component as well as links present at load.

Use the same public site key and exact widget URL as the installed script:

```html
<a data-sitecritter-support="PUBLIC_SITE_KEY"
   href="https://PANEL_ORIGIN/support-widget.php?site=PUBLIC_SITE_KEY"
   target="_blank" rel="noopener noreferrer">Ask support</a>
```

A normal primary click or keyboard Enter opens the already installed dialog.
The iframe stays lazy until the first opening; further links reuse it and retain
the current conversation/draft. Closing returns focus to the link that opened
it, or to the generated floating launcher if that link was removed or hidden.

Only explicitly marked anchors whose key and complete widget URL match that
script are enhanced. Unmarked links, other sites/URLs, named-window targets,
download links, modified clicks and clicks already cancelled by the host keep
their ordinary behavior. The script's floating launcher remains available.
Without working scripts, stylesheet or native dialog support, ordinary links
remain usable; keep a suitable href, target and rel fallback.

The link contains a public widget key, not a visitor conversation capability.
This adds no host-page content inspection, message sending, authentication,
workspace/site activation or provider integration. Existing iframe origin,
sandbox, CSP and postMessage source/origin checks remain in force.
