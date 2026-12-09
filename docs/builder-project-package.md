# Editable SiteCritter Builder project package

A Builder project is an ordinary ZIP saved as **.sitecritter**. It carries editable native design data and original images for a new SiteCritter draft, not a hosted runtime. It is not encrypted or a backup, and it never contains a rendered site, HTML/CSS/JavaScript files, a runnable entry point, or a production release. The existing saved-content JSON download is a separate reference format; it is not a project upload.

## Implemented boundary

**This slice specifies and validates the project.json manifest only.** The validator does not open archives, read any member files, create drafts, upload images, or publish. A valid inventory is not a valid imported project. The archive bytes, each native page body, and destination authority still need independent validation before any user-facing preview or write is enabled.

## Version 1 inventory

The archive root has exactly one project.json. Every other member must be listed by the manifest; no directory entries, alternate names or extra files. JSON objects have the specified fields only. Duplicate fields, version aliases, ambiguous paths, invalid UTF-8, and case/encoding variants of a member path cannot create distinct declarations. Array order is meaningful and is preserved.

| Field | Contract |
| --- | --- |
| format, version | The exact string sitecritter.builder.project and integer 1. This is distinct from the legacy saved-content JSON schema. |
| site | name, accent (six-digit hexadecimal color), footer_text, seo_title and seo_description. The initial manifest does not claim to carry every Builder setting. |
| pages | 1–32 ordered records: id, route, title, seo_title, seo_description, file, bytes, sha256, asset_refs and route_refs. Exactly one canonical route is /. Other routes use lower-case letters, numbers and hyphenated segments. No host, escapes, queries, fragments or trailing-slash aliases. Member file must be pages/{id}.json. |
| assets | 0–64 ordered records: id, file, mime, bytes and sha256. An ID is a local package token, never a database, service, or customer ID. An original image member must be media/{id}.{ext}, where the extension is determined by its supported MIME (JPEG, PNG, WebP or GIF). It has to be referenced by an included page. |
| omitted | protected_pages, unavailable_media and unresolved_links are nonnegative counts, never lists identifying excluded records. They are sender reports, not proof that any content was authorized. |

The manifest is at most 128 KiB; each declared page is at most 256 KiB and each image 2 MiB. Total declared uncompressed member bytes, including the manifest, are at most 16 MiB. A digest is lower-case SHA-256 of the exact member bytes; it can detect a mismatch, never authenticate a sender or grant access. Page and image IDs are lower-case package-local tokens. A page may declare up to 64 distinct image references and 64 distinct local route references. Unmatched declared references are reported in page order, never resolved by guessed URLs or source database identifiers.

## Required gates before use

1. **Source projection.** Read only authorized, same-website saved drafts. Evaluate the complete saved access policy before copying a page. Omit member/protected content or an unverifiable access state before serializing; never strip the policy and carry the restricted content forward. Do not include accounts, secrets, orders, submissions, member records, runtime or release metadata. If an eligible homepage is missing, do not guess a replacement. Include only authorized, available original media referenced by included content.
2. **Exact ZIP and native content validation.** Validate the ZIP inventory before trusting names or extracting: no traversal, links, encrypted or nested archives, decompressed-limit violations, duplicate decoded names or undeclared members. Stream bounded entries and compare actual byte lengths and SHA-256. Verify image MIME and real image bytes. Validate each page with the native Builder block schema and the same access exclusion, and reconcile references from validated fields against the manifest. Raw/unknown block types, access rules and source IDs never become executable or trusted. No outgoing network requests.
3. **Private, destination-bound preview.** Verify the current owner and Builder eligibility of the destination and require a new, eligible draft workspace. Show omitted items, missing references and conflicts without claiming a successful import. Show only the validated editable result; old/live pages and the source are unchanged.
4. **Explicit draft save.** Recheck authorization, destination identity, empty state, package digest, and quota at the write boundary. Assign fresh local page and image IDs, reconcile known in-package routes and asset references, and make the draft operation retry-safe with rollback. A bad or uncertain result must not overwrite an existing draft. Do not publish automatically; use the normal checked publishing flow later on SiteCritter hosting.
