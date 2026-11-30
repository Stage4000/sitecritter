# Review links and proposed redirects in Builder

Open **Website Builder**, then choose **Review links**. **Check links** reviews saved Builder drafts that are available to everyone on the selected website. Save any changes in the page editor first so they are included. External URLs are skipped without making network requests.

To preview proposed redirects, enter up to 20 rules, one per line, using same-site page paths such as `/old-page -> /new-page`. The input limit is 8,192 bytes. Leave it blank to check links by themselves. The report shows the redirect destination and, for a chain, the final destination and number of redirects.

Members-only drafts and drafts whose saved revision cannot be verified keep their addresses. These drafts are excluded from link checks and cannot be redirect destinations. An occupied address cannot be the start of a redirect.

The report gives the number of saved pages checked and says when the review is partial. Each link issue identifies the page, the link and its destination, and what to change. Use **Edit page** beside the issue, save the fix, then run the review again. Proposed rules stay in the current form response so you can revise and recheck them.

The review leaves saved drafts, published pages and redirect rules as they are. Saving and applying redirects, automatic publish-time enforcement, and canonical URL and sitemap updates are outside this preview.
