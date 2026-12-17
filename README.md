
# InlineAMP

InlineAMP is a responsive WordPress blog theme with a traditional two-column layout. It uses standard HTML, CSS, and JavaScript, with its main appearance settings managed through the WordPress Customizer.

[Online Demo](https://hhacker.com)

![theme preview](https://github.com/justid/InlineAMP/raw/master/docs/preview.png)

![theme features](https://github.com/justid/InlineAMP/raw/master/docs/features.png)

## Requires

1. PHP 7 or later

2. Wordpress 5.3

## Code highlighting

Article code is highlighted with [speed-highlight](https://github.com/speed-highlight/core). Explicit language classes such as `language-cpp`, `language-html`, `language-js`, `language-go`, `language-python`, `language-sql`, and `language-json` are supported; unmarked code is detected when possible. C++ uses speed-highlight's C grammar with support for C++ language aliases.

## Multilingual translation

The theme supports Chinese, English, German, Spanish, French, and Japanese with language-prefixed public URLs. Configure the default and enabled languages, DeepSeek API key/model, terminology, and automatic translation in **InlineAMP Translation** in the WordPress admin.

Translations are generated on demand or one post per user-configured WordPress Cron interval in minutes. Untranslated or stale translations fall back to the original post. The admin panel provides translation totals, per-post controls, batch progress, cancellation, error history, and reset actions. Translation requests and workers have a 15-minute execution limit.

The theme calls DeepSeek's OpenAI-compatible `chat/completions` endpoint. Keep the API key private and ensure WordPress Cron can run normally for unattended translation.

## Install

1. Install theme

2. Activate it in **Appearance > Themes**

## Changelog

> v2.1.0

* add six-language prefixed URLs and footer language switching

* add DeepSeek-powered post, category, and tag translation with terminology controls

* add translation progress, cancellation, reset, error reporting, and user-configured WP-Cron automation

* add `<code>` syntax highlighting with automatic language detection

* show featured images at the top of articles

* optimize article body styling and title font sizes

> v2.0.0

* convert InlineAMP from an AMP theme into a standard WordPress theme

* remove the unused sharing component and automatic featured-image generation

* add support for proxying avatar URLs through a self-hosted reverse proxy

* fix the like feature and horizontal overflow caused by `100vw`

* disable the visual editor and allow subsite administrators to use unfiltered HTML

* remove obsolete documentation prompts

> v1.2.4

* fix auto featured image api error

> v1.2.0

* remove my profile widget

* change gravatar address to cat.net cdn

* disabled block editor

* add css style for editor

* add auto featured image

> v1.1.0

* Optimization for big screen( >= 1680 width)

* header area support fullwidth background image

> v1.0.6

* Init version

## TODO

Nothing there

## KEYWORDS

1. Standard HTML

2. Pure CSS

3. SEO Optimized

4. Mobile Friendly

5. Blog Style

## License

![theme thumbnail](https://github.com/justid/InlineAMP/raw/master/docs/thumbnail.png)

ALL Html,CSS,JavaScript,and PHP files are licensed under the GNU General Public License v3:

[http://www.gnu.org/licenses/gpl-3.0.html](http://www.gnu.org/licenses/gpl-3.0.html)

Files under `/js/vendor/speed-highlight` are from [speed-highlight](https://github.com/speed-highlight/core) and use their bundled CC0 1.0 license.
