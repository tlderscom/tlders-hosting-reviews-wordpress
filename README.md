# TLDers Hosting Reviews

Review scorecards for your hosting providers in WordPress: criteria scores, pros and cons, a verdict, review structured data for search engines, visitor star ratings and a ranked "best hosts" table.

**Requires:**
- [TLDers Core](https://github.com/tlderscom/tlders-core-wordpress) **0.3.0 or newer**
- [TLDers Hosting Affiliates](https://github.com/tlderscom/tlders-hosting-affiliates-wordpress), whose providers are reviewed

**Requirements:** WordPress 6.5+, PHP 8.0+.

## Features
- **Scorecard on each provider:** a 0–10 score for each criterion, plus pros, cons, a verdict, "best for" and a review date. The default criteria are Performance, Uptime & reliability, Support, Pricing & value, Ease of use and Features; change them in **TLDers → Reviews**.
- **Overall score:** the average of the criterion scores, with a label (Excellent, Very good, Good, Fair, Poor). It is copied into the provider's star rating (out of 5), so the directory, comparison tables and deals all use your review score. You can turn this off.
- **Scorecard display:** shown on provider pages above or below the content (or only through the shortcode), with score bars, pros and cons, and an affiliate button.
- **Structured data:** schema.org `Review` JSON-LD on provider pages, with the rating, author, date, review text and pros/cons (`positiveNotes`/`negativeNotes`).
- **Visitor ratings:** a 1–5 star picker on comments on provider pages (comments are enabled on providers automatically). A rating is required for top-level comments; replies are exempt. Only approved comments count toward the average.
- **Leaderboard:** a ranked list of providers by overall score.

## Shortcodes
| Example | Shows |
|---|---|
| `[tlders_review provider="bluehost"]` | One provider's scorecard (on a provider page, `provider` is optional) |
| `[tlders_review_table]` | Providers ranked by score |
| `[tlders_review_table type="wordpress" limit="5"]` | Top 5 WordPress hosts |

## Free and Pro
Everything above is free and complete. [TLDers Pro](https://tlders.com/) adds:
- **Visitor ratings per criterion:** visitors rate each criterion, and the averages show next to your scores.
- **Review update log:** dated "Updated on …" notes on the scorecard; price changes are logged automatically.
- **Review FAQ:** questions and answers under each review, with `FAQPage` structured data.
- **Several reviewers:** credit one or more site users, with author boxes and `Person` authors in the structured data.

**Hooks** (version 0.2.0):
- `tlders_review_data` filters the review data; `tlders_review_sections` adds scorecard HTML after the verdict; `tlders_review_bar_extra` adds HTML to each score bar.
- `tlders_review_schema` filters the Review JSON-LD.
- `tlders_review_meta_box` and `tlders_review_saved` extend the review editor; `tlders_review_rating_field` and `tlders_review_rating_saved` extend the visitor rating form.

## Your data
Reviews are post meta on providers and visitor ratings are comment meta. Both are kept on uninstall unless you choose to delete data. See `uninstall.php`.

## Install
Copy this folder to `wp-content/plugins/tlders-hosting-reviews/` (the folder must be named `tlders-hosting-reviews`), or zip it and upload it in **Plugins → Add New → Upload**. Then activate it.
