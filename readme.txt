=== Smart SEO Booster ===
Contributors: anupammo
Tags: seo, audit, schema, performance, optimization
Requires at least: 5.0
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 2.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Comprehensive SEO plugin with advanced content audit, schema markup, and PageSpeed Insights-style reporting for better search engine optimization.

== Description ==

**Smart SEO Booster** is a comprehensive WordPress SEO plugin that provides advanced SEO analysis, content auditing, and optimization recommendations. With a modern PageSpeed Insights-inspired interface, it helps you improve your website's search engine visibility through detailed analysis and actionable insights.

= Key Features =

🚀 **Advanced SEO Audit**
- Comprehensive 20+ point SEO analysis
- Content quality assessment
- Keyword optimization analysis
- Technical SEO validation

📊 **PageSpeed Insights-Style Reporting**
- Modern, professional dashboard
- Color-coded performance indicators
- Detailed metrics and recommendations
- WordPress admin design consistency

🔗 **Link Analysis**
- Internal linking optimization
- Broken link detection
- External link validation
- Anchor text analysis

🖼️ **Image Optimization**
- Alt text validation
- Image size optimization checks
- Descriptive filename analysis
- Performance recommendations

📝 **Content Analysis**
- Content length assessment
- Heading structure validation
- Keyword placement analysis
- Readability improvements

🏗️ **Schema Markup Detection**
- Structured data validation
- Schema implementation recommendations
- Rich snippet optimization

📱 **Social Media Optimization**
- Open Graph tags validation
- Twitter Card optimization
- Social sharing enhancement

⚙️ **Technical SEO**
- Robots.txt validation
- Canonical URL analysis
- SSL and security checks
- URL structure optimization

= WordPress Compatibility =

- **WordPress Version**: 5.0 to 6.8+
- **PHP Version**: 7.4 to 8.3+
- **Theme Support**: Classic and Block themes
- **Multisite**: Compatible
- **SEO Plugin Integration**: Works with Yoast SEO, All in One SEO, RankMath

= Professional Features =

- Modern WordPress admin interface
- Comprehensive SEO scoring system
- Detailed recommendations and action items
- Export-ready audit reports
- Regular updates and improvements

= Perfect For =

- Website owners seeking comprehensive SEO analysis
- Digital marketers and SEO professionals
- WordPress developers and agencies
- Content creators and bloggers
- E-commerce websites and businesses

== Installation ==

= Automatic Installation =

1. Log into your WordPress admin area
2. Go to Plugins → Add New
3. Search for "Smart SEO Booster"
4. Click "Install Now" and then "Activate"
5. Navigate to "SEO Settings" in your admin menu

= Manual Installation =

1. Download the plugin ZIP file
2. Log into your WordPress admin area
3. Go to Plugins → Add New → Upload Plugin
4. Choose the ZIP file and click "Install Now"
5. Activate the plugin
6. Navigate to "SEO Settings" in your admin menu

= Getting Started =

1. After activation, go to **SEO Settings** in your WordPress admin
2. Click on **Audit Report** to run your first SEO analysis
3. Review the comprehensive analysis and recommendations
4. Implement suggested improvements for better SEO performance

= SEO Guru and IndexNow (new in 2.2) =
- **Audit in SEO Guru:** a dashboard widget, a page under Smart SEO Booster and a "Check in SEO Guru" link on every published post and page open a full audit in SEO Guru (score, fixes with copy-paste code, real-visitor speed, PDF report).
- **IndexNow:** your site's key is served automatically at `/smart-seo-booster-indexnow.txt`. Send pages to Bing, Yandex, Seznam and Naver in one click, or switch on automatic sending when you publish or update a post (off by default).

== External services ==

This plugin can connect to the following services. Nothing is sent until you take the action described.

**IndexNow** (api.indexnow.org, operated on behalf of participating search engines such as Microsoft Bing, Yandex, Seznam and Naver)
- What is sent: your site's host name, its IndexNow key and the addresses of the pages being submitted.
- When: when you press "Tell search engines" on the SEO Guru page, or, only if you switch it on, when you publish or update a public post or page. Password-protected and unpublished posts are never sent.
- Terms and privacy: https://www.indexnow.org/terms and https://www.indexnow.org/faq

**SEO Guru** (seoguru.anupammondal.in, by the author of this plugin)
- What is sent: nothing automatically. The "Audit in SEO Guru" and "Check in SEO Guru" links open SEO Guru in your browser with the page address filled in. SEO Guru may then read your public key file at `/smart-seo-booster-indexnow.txt`.
- Only if you press "Connect to SEO Guru" (Smart SEO → SEO Guru; your site must use HTTPS) and approve on SEO Guru:
  - the plugin sends SEO Guru your site's address, its REST API address, your WordPress, plugin and SEO plugin names and versions, and a random secret it creates. It gets back an access key (1 hour) and a renewal key (90 days, replaced each time it's used), kept in your WordPress options;
  - while connected, it reads the site's saved score from SEO Guru for the dashboard widget (at most once an hour), and tells SEO Guru when you undo one of its changes;
  - SEO Guru can then call this site's `/wp-json/seo-guru/v1/` routes, signed with that secret, to read and change the SEO title, meta description, canonical URL, social (Open Graph) tags and indexing of published posts, pages and products, missing image alt text (on the image and the page), and the site's llms.txt. It does this only when you approve a fix in SEO Guru. Changes are written to the SEO plugin you use (Yoast SEO, Rank Math, All in One SEO, SEOPress, or Smart SEO Booster's own fields), listed on the SEO Guru page, and can be undone there.
  - "Disconnect" ends the connection on SEO Guru and deletes the keys from your site.
- Terms: https://seoguru.anupammondal.in/terms · Privacy: https://seoguru.anupammondal.in/privacy

== Frequently Asked Questions ==

= Does this plugin conflict with other SEO plugins? =

No, Smart SEO Booster is designed to work alongside popular SEO plugins like Yoast SEO, All in One SEO, and RankMath. It complements existing SEO tools by providing additional analysis and insights.

= How often should I run an SEO audit? =

We recommend running an SEO audit weekly or after making significant content changes. The plugin provides real-time analysis to help you maintain optimal SEO performance.

= What makes this different from other SEO plugins? =

Smart SEO Booster focuses on comprehensive analysis and reporting with a modern interface. It provides 20+ SEO factors analysis, PageSpeed Insights-style reporting, and actionable recommendations rather than just basic optimization features.

= Is this plugin suitable for beginners? =

Yes! The plugin provides clear, actionable recommendations with explanations. The modern interface makes it easy to understand SEO issues and how to fix them, regardless of your technical expertise.

= Does it work with block themes and Gutenberg? =

Absolutely! Smart SEO Booster is fully compatible with modern WordPress block themes, Gutenberg editor, and classic themes. It adapts to your WordPress setup seamlessly.

= Can I export audit reports? =

The current version provides comprehensive on-screen reports. Export functionality is planned for future releases based on user feedback.

= Is technical support available? =

Yes, we provide support through the WordPress.org support forums. For priority support and feature requests, please visit our GitHub repository.

== Screenshots ==

1. **SEO Audit Dashboard** - Comprehensive overview with PageSpeed Insights-style scoring
2. **Detailed Analysis** - In-depth SEO factor analysis with color-coded indicators
3. **Opportunities Section** - Actionable recommendations for SEO improvements
4. **Content Analysis** - Keyword optimization and content quality assessment
5. **Technical SEO Report** - Advanced technical analysis and recommendations
6. **Settings Panel** - Easy-to-use configuration options

== Changelog ==

= 2.5.0 (2027-01-01) =
* Fix: the automatic schema markup no longer contains the plugin author's details. Before, Organization and About pages listed the author's GitHub and LinkedIn, articles named him as the author, contact and services pages showed his business address and a placeholder phone number, and FAQ pages carried a made-up FAQ. Now articles credit their real author, pages without a real address are described as the site's Organization, and no FAQ markup is invented.
* New: SEO Guru can set a page's structured data (schema.org JSON-LD), for example LocalBusiness with your address and hours, Article or Product. It replaces the automatic markup on that page and can be undone from SEO Guru or the "Changes made from SEO Guru" list.

= 2.4.0 (2027-01-01) =
* New: more fixes from SEO Guru: canonical URL, social (Open Graph) title, description and image, and indexing (index or noindex), written to your SEO plugin like the title and description.
* New: add missing image alt text from SEO Guru. It is saved on the image in the media library and on the page's images that have none; the page's previous content is kept for Undo.
* New: llms.txt. Publish it from SEO Guru; Smart SEO Booster serves it at /llms.txt (unless the site already has a real llms.txt file, which is never changed).
* Undo restores exactly what was stored before, for every field. The change log shows the new fields, and llms.txt by its first line.

= 2.3.0 (2027-01-01) =
* New: Connect to SEO Guru (OAuth with PKCE, HTTPS sites). Shows "Connected as …", the site's saved score on the SEO Guru page and the dashboard widget, and Disconnect.
* New: apply the fixes you approve in SEO Guru (SEO title and meta description) to published posts, pages and products, written to Yoast SEO, Rank Math, All in One SEO, SEOPress or Smart SEO Booster's own fields, never two sets of tags. Requests from SEO Guru are signed (HMAC with the site's own secret, 5-minute window, each used once).
* New: list of changes made from SEO Guru with Undo. An undo in wp-admin is reported back to SEO Guru; a field edited since is left as it is.

= 2.2.0 (2026-12-22) =
* New: SEO Guru page, dashboard widget and "Check in SEO Guru" link on published posts and pages.
* New: IndexNow. The key is served at /smart-seo-booster-indexnow.txt; send pages now, or automatically on publish and update (opt-in).
* SEO Guru's "Tell search engines" button works on this site with no setup.

= 2.1.0 (2025-01-04) =
* **New**: WordPress 6.8 compatibility
* **New**: Comprehensive 20+ point SEO analysis
* **New**: PageSpeed Insights-style modern interface
* **New**: Advanced content quality assessment
* **New**: Image optimization analysis
* **New**: Social media optimization checks
* **New**: Technical SEO validation
* **Improved**: Security enhancements and code sanitization
* **Improved**: WordPress coding standards compliance
* **Improved**: Performance optimizations
* **Fixed**: All reported PHP warnings and notices

= 2.0.0 (2025-01-01) =
* **New**: Complete UI redesign with WordPress admin consistency
* **New**: Advanced schema markup detection
* **New**: Internal and external link analysis
* **New**: Broken link detection
* **New**: Content structure analysis
* **Improved**: Scoring algorithm accuracy
* **Fixed**: Compatibility issues with latest WordPress versions

= 1.1.0 (2024-12-01) =
* **New**: Basic SEO audit functionality
* **New**: Title and meta description analysis
* **New**: Image alt text validation
* **Improved**: Initial plugin architecture
* **Fixed**: Minor bugs and improvements

= 1.0.0 (2024-11-01) =
* Initial release
* Basic SEO analysis features
* WordPress admin integration

== Upgrade Notice ==

= 2.5.0 =
Important fix: the automatic schema markup no longer includes the plugin author's name, address and profiles. Also lets SEO Guru set a page's structured data, with Undo.

= 2.4.0 =
SEO Guru can now fix canonical URLs, social tags, indexing, missing image alt text and llms.txt on connected sites, each with Undo.

= 2.3.0 =
Connect your site to your SEO Guru account to keep its score there and apply approved title and description fixes with Undo. Nothing is sent until you connect.

= 2.2.0 =
Adds IndexNow (tell Bing and others about new and updated pages) and one-click audits in SEO Guru.

= 2.1.0 =
Major update with WordPress 6.8 compatibility, comprehensive SEO analysis, and modern PageSpeed Insights-style interface. Recommended for all users.

= 2.0.0 =
Significant UI improvements and new analysis features. Backup recommended before upgrading.

== Support ==

For support and feature requests:

* **WordPress Support Forum**: [Support Forum](https://wordpress.org/support/plugin/smart-seo-booster/)
* **GitHub Repository**: [GitHub Issues](https://github.com/anupammo/smart-seo-booster/issues)
* **Documentation**: Available in the plugin's Help section

== Contributing ==

We welcome contributions! Visit our [GitHub repository](https://github.com/anupammo/smart-seo-booster) to contribute code, report issues, or suggest features.

== Privacy Policy ==

Smart SEO Booster does not collect or transmit any personal data. All analysis is performed locally on your WordPress installation. External services are contacted only for the actions you take, listed under "External services": IndexNow when you send pages (or switch on automatic sending), and SEO Guru only after you press "Connect to SEO Guru". When connected, SEO Guru receives your site's address and software versions, and the SEO fields, image alt text and llms.txt it reads or changes on your published pages; the email address shown ("Connected as …") comes from your SEO Guru account and is stored in your WordPress options until you disconnect.

== Credits ==

* Developed by [Anupam Mondal](https://github.com/anupammo)
* Inspired by Google PageSpeed Insights interface design
* Built with WordPress coding standards and best practices

