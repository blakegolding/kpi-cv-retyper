# CV Retyper KPI:Health

A WordPress plugin that retypes clinical CVs (doctors and nurses) onto KPI:Health's branded template, using Claude.

Drop in a candidate's Word (.docx) or PDF CV and the tool:

- retypes the **full CV** in the candidate's own words, with no page limit
- removes every contact detail (emails, phone numbers, addresses, postcodes, links) and referees, then double-checks the result and strips anything that was missed
- puts the **GMC number, NMC PIN or HCPC number** in a box at the top
- sorts the CV under clinical headings (Current experience, Previous experience, Education, qualification and registration, Clinical skills and experience, Clinical audits, Publications, and so on), leaving out any heading the CV has nothing for
- flags **employment gaps** in the tool so the person checking the CV can see them. Gaps never appear in the downloads.
- lets you click any text to correct it, or ask Claude for a change in plain English
- downloads an editable **Word** file or a **PDF** with KPI:Health's logo, header and footer

## What you need

- A WordPress site (6.0 or later, PHP 7.4 or later) where you can install plugins. Some cheaper WordPress.com plans don't allow plugins.
- An Anthropic API key from [console.anthropic.com](https://console.anthropic.com). Each retype is billed to that account.

## Install

1. Download **[kpi-cv-retyper.zip](dist/kpi-cv-retyper.zip)** (click it, then the download button). Don't unzip it.
2. In WordPress, go to **Plugins → Add New Plugin → Upload Plugin**, choose the zip, click **Install Now**, then **Activate Plugin**.
3. Go to **Settings → CV Retyper**, paste your Anthropic API key and click **Save Changes**. The status line turns green.
   For extra security you can put the key in `wp-config.php` instead:
   ```php
   define( 'KPI_CVR_API_KEY', 'sk-ant-...' );
   ```
4. Create a page, add a **Shortcode** block containing `[kpi_cv_retyper]` and publish it. A full-width page template gives the tool the most room. There's also an "Open full screen" link under the tool.

To make the tool taller on the page, use `[kpi_cv_retyper height="1100"]`.

## Who can use it

Only logged-in users who can edit posts (Contributor and up) can see or use the tool, so the public can't run up your bill or see candidates' CVs. To limit it to administrators, add this to your theme's `functions.php`:

```php
add_filter( 'kpi_cvr_capability', function () { return 'manage_options'; } );
```

## Privacy

- CV text is sent from your WordPress server to Anthropic's API to be retyped. Nothing is stored on your server.
- Your API key stays on the server and is never sent to the browser.
- Don't commit real CVs to this repository.

## Troubleshooting

- **Retypes time out:** long CVs can take a few minutes. Ask your host to allow PHP requests of at least 5 minutes.
- **Caching plugins:** exclude the tool page and `/?kpi_cvr_app=1` from caching. The plugin already asks caches not to store them.
- **Model:** it uses `claude-sonnet-5-5` by default. You can change it under Settings → CV Retyper.

## Files

| File | What it does |
| --- | --- |
| `kpi-cv-retyper/kpi-cv-retyper.php` | Shortcode, settings page, and the secure endpoint that calls Claude |
| `kpi-cv-retyper/templates/app.html` | The tool's page, shown in a frame so your theme can't restyle it |
| `kpi-cv-retyper/assets/cv-retyper.css` | The tool's styles |
| `kpi-cv-retyper/assets/cv-retyper.js` | The tool's JavaScript (KPI:Health logo built in) |
| `dist/kpi-cv-retyper.zip` | The ready-to-upload plugin |

## Licence

The code is released under the MIT licence (see [LICENSE](LICENSE)). The KPI:Health name and logo belong to KPI:Health and aren't covered by that licence.
