<?php
/**
 * Shared bot user-agent matching regex pattern and helper.
 *
 * Used by buffer-endpoint.php and class-tracking.php.
 *
 * @package Burst
 */

if ( ! defined( 'BURST_BOT_USER_AGENT_REGEX' ) ) {
	// Search engines are matched by crawler name, not by brand. A bare "bing", "duckduckgo",
	// "yandex" or "baidu" also matches the DuckDuckGo browser and the Bing, Yandex and Baidu
	// apps, which are real visitors. Their crawlers carry "bot" or "spider"; BingPreview, BingVideoPreview and the
	// Yandex crawlers without "bot" (YandexImages, YandexMetrika) are covered by their own
	// tokens, with the Yandex app ("YandexSearch/", "YandexSearchBrowser/") excepted. The tracker's pattern in
	// assets/js/src/burst.js follows the same rule.
	define(
		'BURST_BOT_USER_AGENT_REGEX',
		'/\b(?:curl|wget|python|aiohttp|scrapy|httpclient|java|libwww-perl|go-http-client|postmanruntime|insomnia|headlesschrome|phantomjs|selenium|puppeteer|playwright|lighthouse|pagespeed|pingdom|uptimerobot|chatgpt|claude-user|perplexity|mistralai)\b|bot|spider|crawl|slurp|mediapartners|applebot|bing(?:video)?preview|yandex(?!search(?:browser)?\/)|facebookexternalhit|twitterbot|googleother|google-inspectiontool|bytespider|petalbot|ahrefsbot|semrushbot|mj12bot|dotbot|lightpanda/i'
	);
}

if ( ! function_exists( 'burst_is_bot_user_agent' ) ) {
	/**
	 * Check whether a user agent string belongs to an automated bot, scraper, or CLI tool.
	 *
	 * @param string $ua User-Agent string.
	 * @return bool True if the UA matches known bot patterns or is empty.
	 */
	function burst_is_bot_user_agent( string $ua ): bool {
		$trimmed = trim( $ua );
		if ( '' === $trimmed ) {
			return true;
		}

		// Cubot is a phone brand whose name contains "bot". Take the brand name out before
		// matching, so only that token is excused and every other pattern still applies.
		$without_cubot = str_ireplace( 'cubot', ' ', $trimmed );

		return (bool) preg_match( BURST_BOT_USER_AGENT_REGEX, $without_cubot );
	}
}
