/**
 * Types for `burst_settings` localized by PHP (`trait-admin-helper.php` + filters).
 */

export interface BurstMenuPro {
	url: string;
	text: string;
}

export interface BurstMenuGroup {
	id: string;
	title: string;
	pro?: BurstMenuPro;
}

export interface BurstMenuItem {
	id: string;
	group_id: string;
	title: string;
	groups: BurstMenuGroup[];
	hidden?: boolean;
	capabilities?: string;
}

export interface BurstMenuPage {
	id: string;
	title: string;
	default_hidden: boolean;
	menu_items: BurstMenuItem[];
	capabilities: string;
	menu_slug: string;
	show_in_admin: boolean;
	show_in_admin_plugin_overview?: boolean;
	shareable?: boolean;
	pro?: boolean;
	location?: 'left' | 'right';
}

export type BurstMenuConfig = BurstMenuPage[] | Record<number, BurstMenuPage>;

export interface BurstCommunityPercentiles {
	p5: number;
	p10: number;
	p25: number;
	p50: number;
	p75: number;
	p90: number;
	p95: number;
}

export interface BurstCommunityDistribution {
	percentiles: BurstCommunityPercentiles;
	average: number;
}

/** Uptime piles up at 100%, so the share of sites without downtime comes with the percentiles. */
export interface BurstCommunityUptime extends BurstCommunityDistribution {
	share_without_downtime: number;
}

export interface BurstCommunityData {
	range: { min: number; max: number | null };
	sample_size: number;
	insufficient_data?: boolean;

	/** Metrics the endpoint filled from all sites because the visitor range had too few values. */
	fallback_metrics?: string[];
	bounce_rate?: BurstCommunityDistribution;
	pageviews_per_session?: BurstCommunityDistribution;
	time_per_session?: BurstCommunityDistribution;
	new_visitors_percentage?: { average: number };
	conversion_rate?: BurstCommunityDistribution;
	average_time_on_page?: BurstCommunityDistribution;

	/** Average page weight per pageview, in bytes. */
	average_page_weight?: BurstCommunityDistribution;

	/** Estimated CO2 per pageview, in grams. */
	co2_per_pageview?: BurstCommunityDistribution;

	/** Order conversion rate of stores, as a percentage. */
	ecommerce_conversion_rate?: BurstCommunityDistribution;

	/** Share of carts that are abandoned, as a percentage. */
	abandoned_cart_rate?: BurstCommunityDistribution;

	/** Monthly recurring revenue lost to cancellations, as a percentage. */
	revenue_churn?: BurstCommunityDistribution;

	/** Uptime over the last 30 days of sites with a monitor, as a percentage. */
	uptime_percent?: BurstCommunityUptime;
	devices?: {
		desktop: number;
		tablet: number;
		mobile: number;
		other: number;
	};
}

export interface BurstTourStep {
	id: string;
	feature_id: string;
	title: string;
	text: string;
	pro?: boolean;
	anchor: string;
	placement?: 'top' | 'bottom' | 'left' | 'right' | 'center' | 'auto';
	action?: string;
	route?: string;
	delay?: number;
}

/**
 * Script localization object on `window.burst_settings`.
 */
/** Safe license display data; never contains the shared network key. */
export interface NetworkLicenseData {
	managed: boolean;
	cleanupPending: boolean;
	status: string;
	tier: string;
	expires: string;
	canManage: boolean;
	url: string;
	activationLimit: number;
	activationsLeft: number;
	subscriptionStatus: string;
	hasSubscriptionInfo: boolean;
	isLifetime: boolean;
	isTrial: boolean;
	trialRemainingDays: number;
}

export interface BurstSettings {
	networkLicense?: NetworkLicenseData;
	burst_version: string;

	/** PHP may localize as boolean or `"1"` / `"0"`. */
	is_pro: boolean | string;

	/** The year in review: the story year and whether the dashboard links to it. */
	year_in_review?: { year: number; show_entry: boolean };
	plugin_url: string;
	installed_by?: string;
	rest_url: string;
	site_url: string;
	home_url: string;
	admin_ajax_url: string;
	dashboard_url: string;

	/** Base url of wp-admin, with a trailing slash. */
	admin_url?: string;
	network_link?: string;
	nonce: string;
	burst_nonce: string;
	current_ip?: string;
	user_roles: Record<string, string>;
	view_sales_burst_statistics: boolean;
	manage_burst_statistics: boolean;
	can_install_plugins: boolean;

	/** False for share viewers and inside a MainWP dashboard, where links into wp-admin do not work. */
	can_edit_posts?: boolean;
	share_link_permissions?: Record<string, unknown>;
	json_translations: string[];
	date_format: string;
	gmt_offset: string | number;
	burst_activation_time: number;
	date_ranges: string[];
	time_format: string;
	burst_date_picker_start_date: number;
	menu: BurstMenuConfig;
	fields?: Record<string, unknown>;

	/** Channel new reports start with (Report::get_default_channels()). */
	default_report_channels?: 'email' | 'both';

	/** Required start of a Slack webhook URL. Localized by Pro only. */
	slack_webhook_prefix?: string;
	chat_availability?: Record<string, unknown>;
	shouldLoadEcommerce?: boolean;
	ecommerceActivationTime?: number;
	countries?: Record<string, string>;
	continents?: Record<string, string>;
	community_data?: BurstCommunityData | null;
	tour?: {
		active?: boolean;
		tour_id?: string;
		steps?: BurstTourStep[];
		completed_features?: string[];
		mock_data_enabled?: boolean;
		last_section?: string;
		completed?: boolean;
	};
	is_mainwp?: boolean;
	root?: string;
	child_token?: string;

	/** True once the first external-links scraping cycle has completed. */
	external_links_first_cycle_completed?: boolean;

	/** The goal types the server accepts, from get_goal_fields(). */
	goal_types?: string[];

	/** True when file download tracking is enabled. */
	track_downloads?: boolean;

	/** File extensions recognized as downloads. */
	download_extensions?: string[];

	/** True when the site records custom events; the settings fields are manage-only, so viewers read it here. */
	custom_events_enabled?: boolean;

	/** True when essentials mode is on; viewers read it here because they get no settings fields. */
	essentials_mode?: boolean;

	/** Feature slugs essentials mode turns off (`burst_non_essential_features`). */
	non_essential_features?: string[];

	/** Pro license bootstrap (localized before React Query fetch). */
	licenseStatus?: string;
	tier?: string;
	activationLimit?: number;
	activationsLeft?: number;
	licenseExpiresDate?: string;
	licenseIsLifetime?: boolean;

	/** Pro Campaign URL Builder flags localized per user/request. */
	campaign_builder_enabled?: boolean | string;
	campaign_last_preset?: string;
	locale?: string;
}

declare global {
	interface Window {
		burst_settings: BurstSettings;
		wp?: {
			media?: ( options?: Record<string, unknown> ) => {
				on: ( event: string, callback: () => void ) => void;
				open: () => void;
				state: () => {
					get: ( stateName: string ) => {
						first: () => {
							toJSON: () => {
								filename?: string;
								url?: string;
							};
						};
					};
				};
			};
		};
	}
}

export {};
