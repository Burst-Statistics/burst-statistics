<?php
namespace Burst\Admin\AI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether Burst can reach an AI provider through the WordPress AI client.
 *
 * Since WordPress 7.0 the AI client ships in core; a provider plugin (such as
 * AI Provider for Anthropic) with a key makes it usable. The WordPress AI plugin
 * is optional and only adds connector approvals. This is independent of the
 * Abilities API setting: the chat, the report summaries, the content ideas, the
 * plugin suggestions and the data sharing all read the same availability.
 */
class Ai_Client {

	/**
	 * Ensure AI provider request authentication is set from connector options.
	 */
	public function prime_ai_provider_authentication(): void {
		$registry = $this->get_ai_registry();
		if ( null === $registry ) {
			return;
		}

		// A key from an environment variable or constant is already set by the AI client itself.
		foreach ( $registry->getRegisteredProviderIds() as $provider_id ) {
			$api_key = get_option( $this->get_provider_key_option_name( $provider_id ), '' );

			if ( ! is_string( $api_key ) || '' === $api_key ) {
				continue;
			}

			try {
				$provider_class = $registry->getProviderClassName( $provider_id );
				$auth_method    = $provider_class::metadata()->getAuthenticationMethod();
				$auth_class     = $auth_method ? $auth_method->getImplementationClass() : null;

				if ( ! is_string( $auth_class ) || ! class_exists( $auth_class ) || ! method_exists( $auth_class, 'fromArray' ) ) {
					continue;
				}

				$registry->setProviderRequestAuthentication(
					$provider_id,
					$auth_class::fromArray( [ 'apiKey' => $api_key ] )
				);
			} catch ( \Throwable $e ) {
				continue;
			}
		}
	}

	/**
	 * Provide non-sensitive AI provider diagnostics for troubleshooting.
	 *
	 * @return array<string, mixed>
	 */
	public function get_ai_provider_diagnostics(): array {
		$registry = $this->get_ai_registry();
		if ( null === $registry ) {
			return [ 'ai_client_loaded' => false ];
		}

		try {
			$providers      = [];
			$registered_ids = $registry->getRegisteredProviderIds();
			if ( empty( $registered_ids ) ) {
				$registered_ids = [ 'openai', 'anthropic', 'google' ];
			}

			foreach ( $registered_ids as $provider_id ) {
				$providers[ $provider_id ] = [
					'api_key_present' => $this->is_provider_configured( $provider_id ),
				];
			}

			return [
				'ai_client_loaded' => true,
				'providers'        => $providers,
			];
		} catch ( \Throwable $e ) {
			return [
				'ai_client_loaded' => true,
				'error'            => $e->getMessage(),
			];
		}
	}

	/**
	 * Whether a provider plugin, such as AI Provider for Anthropic, is registered with the AI client.
	 *
	 * Since WordPress 7.0 the AI client ships in core, so a provider plugin is
	 * all a site needs; the WordPress AI plugin is optional.
	 *
	 * @return bool True when the AI client has at least one registered provider.
	 */
	private function is_ai_provider_active(): bool {
		$registry = $this->get_ai_registry();

		return null !== $registry && [] !== $registry->getRegisteredProviderIds();
	}

	/**
	 * The AI client's provider registry, with the known provider plugins registered.
	 *
	 * @return object|null The AI client's ProviderRegistry, or null when the AI client is not loaded.
	 */
	public function get_ai_registry(): ?object {
		if ( ! class_exists( '\\WordPress\\AiClient\\AiClient' ) ) {
			return null;
		}

		try {
			$registry = \WordPress\AiClient\AiClient::defaultRegistry();
		} catch ( \Throwable $e ) {
			return null;
		}

		$this->ensure_ai_providers_registered( $registry );

		return $registry;
	}

	/**
	 * Name of the option in which Settings > Connectors stores a provider's API key.
	 *
	 * @param string $provider_id AI client provider id.
	 * @return string Option name.
	 */
	private function get_provider_key_option_name( string $provider_id ): string {
		return 'connectors_ai_' . str_replace( '-', '_', $provider_id ) . '_api_key';
	}

	/**
	 * Whether a provider can authenticate: it needs no key, or its key is set.
	 *
	 * The AI client reads a key from an environment variable or constant before
	 * the option, so all three count. The names come from the connector that
	 * core registers for the provider.
	 *
	 * @param string $provider_id AI client provider id.
	 * @return bool True when the provider has what it needs to authenticate.
	 */
	public function is_provider_configured( string $provider_id ): bool {
		$authentication = [];
		// wp_get_connector() raises a notice for an unknown id: core only builds connectors for providers registered before init 15.
		if ( function_exists( 'wp_is_connector_registered' ) && function_exists( 'wp_get_connector' ) && wp_is_connector_registered( $provider_id ) ) {
			$connector      = wp_get_connector( $provider_id );
			$authentication = is_array( $connector ) && is_array( $connector['authentication'] ?? null ) ? $connector['authentication'] : [];
		}

		if ( isset( $authentication['method'] ) && 'api_key' !== $authentication['method'] ) {
			return true;
		}

		$env_var_name = is_string( $authentication['env_var_name'] ?? null ) ? $authentication['env_var_name'] : '';
		if ( '' !== $env_var_name ) {
			$env_value = getenv( $env_var_name );
			if ( is_string( $env_value ) && '' !== $env_value ) {
				return true;
			}
		}

		$constant_name = is_string( $authentication['constant_name'] ?? null ) ? $authentication['constant_name'] : '';
		if ( '' !== $constant_name && defined( $constant_name ) ) {
			$constant_value = constant( $constant_name );
			if ( is_string( $constant_value ) && '' !== $constant_value ) {
				return true;
			}
		}

		$setting_name = is_string( $authentication['setting_name'] ?? null ) ? $authentication['setting_name'] : $this->get_provider_key_option_name( $provider_id );
		$api_key      = get_option( $setting_name, '' );

		return is_string( $api_key ) && '' !== $api_key;
	}

	/**
	 * Determine whether the WordPress AI plugin is active.
	 *
	 * Only its connector approvals depend on it: the AI features themselves
	 * need a provider plugin, not this plugin. Uses plugin option lists as
	 * primary source so REST/admin contexts are consistent. On multisite,
	 * also checks network-wide activated plugins.
	 *
	 * @return bool True when the WordPress AI plugin is loaded and active.
	 */
	private function is_wp_ai_plugin_active(): bool {
		$runtime_loaded = function_exists( 'wp_ai_client_prompt' ) ||
			class_exists( 'WP_AI_Client_Ability_Function_Resolver' ) ||
			class_exists( 'WordPress\\AiClient\\AiClient' );

		$ai_basename = $this->get_ai_plugin_basename();
		// Check site-level active plugins.
		$active_plugins = get_option( 'active_plugins', [] );
		$option_check   = is_array( $active_plugins ) && in_array( $ai_basename, $active_plugins, true );

		// On multisite, also check network-wide activated plugins.
		if ( ! $option_check && is_multisite() ) {
			$network_plugins = get_site_option( 'active_sitewide_plugins', [] );
			$option_check    = is_array( $network_plugins ) && array_key_exists( $ai_basename, $network_plugins );
		}

		return $runtime_loaded && $option_check;
	}

	/**
	 * Shared AI client and provider availability payload (ignores the Abilities setting).
	 *
	 * Checks the AI client, an active provider plugin, a provider API key and
	 * connector approvals without gating on whether the Abilities API setting is enabled.
	 *
	 * @return array{enabled: bool, ai_provider_active: bool, ai_client_loaded: bool, has_configured_provider: bool, has_approved_connectors: bool, missing_approvals: string[]}
	 */
	public static function get_availability(): array {
		$instance = new self();
		$payload  = $instance->build_ai_client_availability();

		return apply_filters( 'burst_ai_client_availability', $payload );
	}

	/**
	 * Build AI client and provider availability flags without checking the Abilities setting.
	 *
	 * @return array{enabled: bool, ai_provider_active: bool, ai_client_loaded: bool, has_configured_provider: bool, has_approved_connectors: bool, missing_approvals: string[]}
	 */
	public function build_ai_client_availability(): array {
		$client_type = 'none';
		if ( function_exists( 'wp_ai_client_prompt' ) ) {
			$client_type = 'wp_ai_client_prompt';
		} elseif ( function_exists( 'WordPress\\AI\\get_ai_service' ) ) {
			$client_type = 'get_ai_service';
		} elseif ( class_exists( '\\WordPress\\AiClient\\AiClient' ) ) {
			$client_type = 'AiClient';
		}

		// Core lets a site switch AI off (WP_AI_SUPPORT or the wp_supports_ai filter); the client then refuses every prompt.
		$ai_client_loaded   = 'none' !== $client_type && ( ! function_exists( 'wp_supports_ai' ) || wp_supports_ai() );
		$ai_provider_active = $ai_client_loaded && $this->is_ai_provider_active();

		// Connector approvals are a feature of the WordPress AI plugin; its options stay behind when it is deactivated.
		$connector_approvals_enabled = $this->is_wp_ai_plugin_active()
			&& (bool) get_option( 'wpai_features_enabled', false )
			&& (bool) get_option( 'wpai_feature_connector-approval_enabled', false );
		$connector_approvals_missing = false;
		$missing_approvals_list      = [];

		$has_configured_provider = false;
		if ( $ai_provider_active ) {
			$diagnostics = $this->get_ai_provider_diagnostics();
			$providers   = isset( $diagnostics['providers'] ) && is_array( $diagnostics['providers'] )
				? $diagnostics['providers']
				: [];

			foreach ( $providers as $provider_id => $provider ) {
				if ( is_array( $provider ) && ! empty( $provider['api_key_present'] ) ) {
					$has_configured_provider = true;

					if ( $connector_approvals_enabled ) {
						// Check the three approvals for this provider connector.
						$burst_basename    = defined( 'BURST_PLUGIN' ) ? BURST_PLUGIN : 'burst-pro/burst-pro.php';
						$ai_basename       = $this->get_ai_plugin_basename();
						$provider_basename = $this->get_connector_plugin_basename( $provider_id );

						$burst_approved    = $this->is_caller_approved( $burst_basename, $provider_id );
						$ai_approved       = $this->is_caller_approved( $ai_basename, $provider_id );
						$provider_approved = empty( $provider_basename ) || $this->is_caller_approved( $provider_basename, $provider_id );

						if ( ! $burst_approved || ! $ai_approved || ! $provider_approved ) {
							$connector_approvals_missing = true;

							if ( ! $burst_approved ) {
								$missing_approvals_list[] = 'Burst';
							}
							if ( ! $ai_approved ) {
								$missing_approvals_list[] = 'WordPress AI';
							}
							if ( ! $provider_approved ) {
								$provider_names           = [
									'openai'    => 'OpenAI',
									'anthropic' => 'Anthropic',
									'google'    => 'Google',
								];
								$provider_name            = $provider_names[ $provider_id ] ?? ucwords( $provider_id );
								$missing_approvals_list[] = $provider_name . ' Provider';
							}
						}
					}
					break;
				}
			}
		}

		$enabled = $ai_provider_active && $has_configured_provider && ! $connector_approvals_missing;

		return [
			'enabled'                 => $enabled,
			'ai_provider_active'      => $ai_provider_active,
			'ai_client_loaded'        => $ai_client_loaded,
			'has_configured_provider' => $has_configured_provider,
			'has_approved_connectors' => ! $connector_approvals_missing,
			'missing_approvals'       => array_values( array_unique( $missing_approvals_list ) ),
		];
	}

	/**
	 * Whether a provider class is already in memory.
	 *
	 * Never triggers the autoloader: the provider plugins are optional and
	 * their files must not be loaded from here. The class name arrives as a
	 * plain string on purpose, so static analysis does not resolve the
	 * (absent) class and flag the check as always false.
	 *
	 * @param string $provider_class Fully qualified provider class name.
	 * @return bool True when the class is already loaded.
	 */
	private function is_provider_class_loaded( string $provider_class ): bool {
		return class_exists( $provider_class, false );
	}

	/**
	 * Register known provider classes if they are installed but not yet registered.
	 *
	 * @param object $registry AI provider registry instance.
	 */
	private function ensure_ai_providers_registered( object $registry ): void {
		if ( ! method_exists( $registry, 'hasProvider' ) || ! method_exists( $registry, 'registerProvider' ) ) {
			return;
		}

		$providers = [
			'WordPress\\AnthropicAiProvider\\Provider\\AnthropicProvider',
			'WordPress\\OpenAiProvider\\Provider\\OpenAiProvider',
			'WordPress\\GoogleAiProvider\\Provider\\GoogleProvider',
		];

		foreach ( $providers as $provider_class ) {
			if ( ! $this->is_provider_class_loaded( $provider_class ) ) {
				continue;
			}

			if ( $registry->hasProvider( $provider_class ) ) {
				continue;
			}

			try {
				$registry->registerProvider( $provider_class );
			} catch ( \Throwable $e ) {
				continue;
			}
		}
	}

	/**
	 * Get the plugin basename for the WordPress AI plugin.
	 *
	 * Falls back to 'ai/ai.php' if WPAI_PLUGIN_FILE is not defined.
	 *
	 * @return string Plugin basename, e.g. 'ai/ai.php'.
	 */
	private function get_ai_plugin_basename(): string {
		if ( defined( 'WPAI_PLUGIN_FILE' ) ) {
			return plugin_basename( WPAI_PLUGIN_FILE );
		}
		return 'ai/ai.php';
	}

	/**
	 * Check if a caller is approved for a connector in Connector Approvals.
	 *
	 * @param string $caller_basename Plugin basename of the caller, e.g. 'burst-pro/burst-pro.php'.
	 * @param string $connector_id    Connector (provider) id.
	 * @return bool True when the caller is approved for the connector.
	 */
	private function is_caller_approved( string $caller_basename, string $connector_id ): bool {
		if ( class_exists( 'WordPress\\AI\\Connector_Approval\\Approvals_Store' ) ) {
			try {
				$store = new \WordPress\AI\Connector_Approval\Approvals_Store();
				return $store->is_approved( $caller_basename, $connector_id );
			} catch ( \Throwable $e ) {
				// Fallback to manual check.
				unset( $e );
			}
		}

		// Manual check fallback.
		$approvals = get_option( 'wpai_connector_approvals', [] );
		if ( ! is_array( $approvals ) ) {
			return false;
		}

		// Check exact match.
		if ( ! empty( $approvals[ $caller_basename ][ $connector_id ] ) ) {
			return true;
		}

		// Check bare slug match (e.g. if stored as 'ai' instead of 'ai/ai.php').
		$slug = dirname( $caller_basename );
		if ( '.' !== $slug && '' !== $slug && ! empty( $approvals[ $slug ][ $connector_id ] ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Get the plugin basename for a connector ID.
	 *
	 * @param string $connector_id Connector (provider) id.
	 * @return string Plugin basename of the provider plugin, or '' when unknown.
	 */
	private function get_connector_plugin_basename( string $connector_id ): string {
		$connectors = [];
		if ( function_exists( 'WordPress\\AI\\get_ai_connectors' ) ) {
			$connectors = \WordPress\AI\get_ai_connectors( false );
		} elseif ( function_exists( 'wp_get_connectors' ) ) {
			$connectors = wp_get_connectors();
		}

		if ( is_array( $connectors ) && isset( $connectors[ $connector_id ] ) ) {
			$connector_data = $connectors[ $connector_id ];
			if ( isset( $connector_data['plugin'] ) && is_array( $connector_data['plugin'] ) ) {
				$plugin_data = $connector_data['plugin'];
				if ( ! empty( $plugin_data['file'] ) && is_string( $plugin_data['file'] ) ) {
					return $plugin_data['file'];
				}
				if ( ! empty( $plugin_data['plugin_file'] ) && is_string( $plugin_data['plugin_file'] ) ) {
					return $plugin_data['plugin_file'];
				}
				if ( ! empty( $plugin_data['pluginFile'] ) && is_string( $plugin_data['pluginFile'] ) ) {
					return $plugin_data['pluginFile'];
				}
			}
		}

		// Fallbacks for known providers if metadata is missing.
		$known_fallbacks = [
			'anthropic' => 'connectors-ai-anthropic/connectors-ai-anthropic.php',
			'openai'    => 'connectors-ai-openai/connectors-ai-openai.php',
			'google'    => 'connectors-ai-google/connectors-ai-google.php',
		];

		return $known_fallbacks[ $connector_id ] ?? '';
	}
}
