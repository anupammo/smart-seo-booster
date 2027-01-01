# Changelog

All notable changes to Smart SEO Booster will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.5.0] - 2027-01-01

### Fixed
- Automatic schema templates (`schema/*.php`) contained the plugin author's own details, so every site with schema turned on published them: `sameAs` links to his GitHub and LinkedIn on Organization, his name as every Article's author and as the Person on About pages, his business name, street address and a placeholder phone on contact and services pages, and a made-up FAQ. Now: Organization uses only the site name, address and icon; Article credits the post's author and uses its featured image; LocalBusiness without an address falls back to Organization; About pages are an `AboutPage` about the site; FAQ markup is never invented. Output is escaped with `JSON_HEX_TAG`.

### Added
- SEO Guru protocol v1.2: `schema/get` and `schema/set` for a page's JSON-LD (an object or list of objects with a schema.org `@context` and an `@type` or `@graph`, 20,000 characters at most; `''` removes it). It is stored in the `_seo_guru_schema` post meta, or the `smart_seo_home_schema` option (not autoloaded) for a home page that lists posts. It is printed in `wp_head` and replaces the automatic markup on that page. It is logged as "Structured data" with Undo; `status.fields` includes `schema`.

## [2.4.0] - 2027-01-01

### Added
- SEO Guru protocol v1.1 (`includes/class-seo-guru-rest.php`): `meta/get` and `meta/set` also handle `canonical`, `ogTitle`, `ogDescription`, `ogImage` and `robots` (index/noindex) for Yoast SEO, Rank Math, All in One SEO, SEOPress and Smart SEO Booster's own fields; `status.fields` lists them.
- `alt/set`: alt text for an image, on its media library item (`_wp_attachment_image_alt`) and on the page's `<img>` tags that have none (WP_HTML_Tag_Processor; size variants and `wp-image-<id>` match).
- `site/get` and `site/set` for llms.txt, stored in the `smart_seo_llms_txt` option and served at `/llms.txt` (text/plain, noindex) unless a real file exists.

### Changed
- Change log table version 2: `before_raw`, `after_raw` and `detail` columns. Undo puts back the exact stored state (every meta key or AIOSEO column the field touched, the previous post content for alt text), and refuses if it was edited since.
- The SEO Guru page lists the new fields and shows llms.txt by its first line, with a "Served by Smart SEO Booster · View" row.

## [2.3.0] - 2027-01-01

### Added
- Connect to SEO Guru (`includes/class-seo-guru-account.php`): OAuth 2.1 with PKCE (client `wordpress`), the token exchange, registering the site with a random secret, refresh with rotation (an ended connection is forgotten), Disconnect (ends the connection on SEO Guru and revokes the key), and the saved score on the SEO Guru page and dashboard widget (cached 1 hour). HTTPS sites only.
- Signed REST routes for SEO Guru (`includes/class-seo-guru-rest.php`): `/wp-json/seo-guru/v1/status`, `meta/get`, `meta/set`, `undo`; HMAC-SHA256 over timestamp, nonce, method, route and body hash; 5-minute window; each nonce used once. Writes only the SEO title and meta description of published content, into Yoast SEO, Rank Math, All in One SEO, SEOPress or Smart SEO Booster's own fields.
- Change log table `{prefix}ssb_seo_guru_changes` with Undo in wp-admin (reported back to SEO Guru); removed on uninstall.
- readme: "External services" and privacy sections describe the connection.

## [2.2.0] - 2026-12-22

### Added
- SEO Guru gateway: page under Smart SEO Booster, dashboard widget and a "Check in SEO Guru" row action on published posts and pages (`includes/class-seo-guru.php`).
- IndexNow: key generated on first use and served at `/smart-seo-booster-indexnow.txt` and `/{key}.txt`; manual "Tell search engines" form; optional automatic submission on publish/update (off by default, throttled to once a minute per post, skipped on local and development environments).
- readme: "External services" section for IndexNow and SEO Guru.

## [2.1.0] - 2025-01-04

### Added
- WordPress 6.8 compatibility and testing
- Comprehensive 20+ point SEO analysis framework
- PageSpeed Insights-style modern interface design
- Advanced content quality assessment algorithms
- Image optimization analysis and recommendations
- Social media optimization checks (Open Graph, Twitter Cards)
- Technical SEO validation (robots.txt, SSL, URL structure)
- Security enhancements with proper nonce verification
- Input sanitization and output escaping throughout
- Comprehensive error handling and user feedback
- Enhanced WordPress coding standards compliance
- Performance optimizations for large sites

### Improved
- Security: Added nonce verification for all form submissions
- Security: Implemented proper input sanitization and output escaping
- Security: Enhanced user capability checks throughout admin area
- Performance: Optimized database queries and caching
- UI/UX: Modern WordPress admin design consistency
- Accessibility: Enhanced keyboard navigation and screen reader support
- Code quality: Full PSR-12 and WordPress coding standards compliance

### Fixed
- All PHP warnings and notices in audit report template
- Undefined variable errors in comprehensive analysis
- Compatibility issues with latest WordPress versions
- Template file loading with proper security checks
- Asset loading with proper versioning for cache busting

### Security
- Implemented WordPress security best practices
- Added proper user capability verification
- Enhanced data validation and sanitization
- Prevented direct file access throughout plugin

## [2.0.0] - 2025-01-01

### Added
- Complete UI redesign with WordPress admin consistency
- Advanced schema markup detection and validation
- Internal and external link analysis functionality
- Broken link detection algorithms
- Content structure analysis and recommendations
- Enhanced scoring algorithm with weighted factors
- Modern CSS with WordPress admin color variables
- Responsive design for mobile and tablet devices

### Changed
- Menu structure reorganization for better user experience
- Plugin architecture refactoring for modularity
- Database queries optimization for better performance
- Template system enhancement for easier customization

### Fixed
- Compatibility issues with WordPress 6.4+
- PHP 8.0+ compatibility improvements
- Template loading errors in certain configurations
- CSS conflicts with admin themes

## [1.1.0] - 2024-12-01

### Added
- Basic SEO audit functionality
- Title and meta description analysis
- Image alt text validation
- H1 tag structure analysis
- Basic robots.txt validation
- Initial plugin settings framework

### Improved
- Plugin architecture for better extensibility
- Error handling and user feedback
- Code documentation and comments

### Fixed
- Minor bugs in data processing
- Template rendering issues
- Localization string corrections

## [1.0.0] - 2024-11-01

### Added
- Initial release of Smart SEO Booster
- Dynamic JSON-LD schema injection for multiple types
- Basic content audit features
- Internal link analysis functionality
- WordPress admin dashboard integration
- Localization support with .pot file
- Basic settings and configuration options

### Features
- Schema types: Article, FAQ, LocalBusiness, Organization, ProfilePage
- Content metrics: word count, headings, image coverage
- Link analysis: internal link mapping and quality assessment
- Admin interface: clean, intuitive dashboard design
- Compatibility: WordPress 5.2+ and PHP 7.4+

---

## Release Information

### Versioning Strategy
- **Major versions** (x.0.0): Significant feature additions, major UI changes, or breaking changes
- **Minor versions** (x.y.0): New features, enhancements, or notable improvements
- **Patch versions** (x.y.z): Bug fixes, security updates, or minor improvements

### Support Policy
- **Latest major version**: Full support with new features and security updates
- **Previous major version**: Security updates and critical bug fixes for 12 months
- **Older versions**: Community support only

### WordPress Compatibility
- **Current target**: WordPress 5.0 - 6.8+
- **PHP requirement**: 7.4 - 8.3+
- **Testing matrix**: Latest 3 WordPress versions with PHP 7.4, 8.0, 8.1, 8.2, 8.3

### Security Updates
Security vulnerabilities are addressed with highest priority. Users are encouraged to update immediately when security releases are available.

## Contributing

We welcome contributions! Please see our [Contributing Guidelines](CONTRIBUTING.md) for details on:
- Code standards and style guides
- Testing requirements
- Submission process
- Bug reporting guidelines

## Links

- [WordPress Plugin Directory](https://wordpress.org/plugins/smart-seo-booster/)
- [GitHub Repository](https://github.com/anupammo/smart-seo-booster)
- [Documentation](https://github.com/anupammo/smart-seo-booster/wiki)
- [Issue Tracker](https://github.com/anupammo/smart-seo-booster/issues)