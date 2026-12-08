import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import Icon from '@/utils/Icon';
import { adminUrl } from '@/utils/adminUrl';
import type { AiAvailability } from '@/api/getContentRecommendationsData';

interface AiSetupNoticeProps {
	ai: AiAvailability;
}

interface SetupStep {
	message: string;

	/** Omitted when no settings page can fix the step. */
	button?: string;
	href?: string;
}

/**
 * Work out which part of the AI setup is missing.
 *
 * @param ai - AI availability flags from the status endpoint.
 * @return Message and button for the first missing step.
 */
const resolveSetupStep = ( ai: AiAvailability ): SetupStep => {
	if ( ! ai.ai_client_loaded ) {
		return {
			message: __( 'Content ideas need WordPress 7.0 or later, with AI switched on.', 'burst-statistics' )
		};
	}

	if ( ! ai.ai_provider_active ) {
		return {
			message: __( 'Activate an AI provider plugin, such as AI Provider for Anthropic, to turn these searches into article ideas and outlines.', 'burst-statistics' ),
			button: __( 'Set up AI', 'burst-statistics' ),
			href: adminUrl( 'options-connectors.php' )
		};
	}

	if ( ! ai.has_configured_provider ) {
		return {
			message: __( 'Add the API key of your AI provider to turn these searches into article ideas and outlines.', 'burst-statistics' ),
			button: __( 'Set up AI', 'burst-statistics' ),
			href: adminUrl( 'options-connectors.php' )
		};
	}

	return {
		message: 0 < ai.missing_approvals.length ?
			sprintf(

				/* translators: %s: comma-separated list of connectors that need approval. */
				__( 'Approve these connectors in the WordPress AI plugin to get article ideas and outlines: %s.', 'burst-statistics' ),
				ai.missing_approvals.join( ', ' )
			) :
			__( 'Approve the AI connectors in the WordPress AI plugin to get article ideas and outlines.', 'burst-statistics' ),
		button: __( 'Connector Approvals', 'burst-statistics' ),
		href: adminUrl( 'tools.php?page=ai-connector-approval' )
	};
};

/**
 * Notice above the search terms list that names the missing part of the AI setup.
 *
 * @param props    - Component properties.
 * @param props.ai - AI availability flags from the status endpoint.
 * @return The notice, with a button to the right settings page when one can fix the step.
 */
export const AiSetupNotice: React.FC<AiSetupNoticeProps> = ({ ai }) => {
	const step = resolveSetupStep( ai );

	return (
		<div className="rounded-xl border border-blue-200 bg-blue-50/70 p-3.5 flex flex-col gap-2" style={{ gap: '8px' }}>
			<div className="flex items-start gap-2">
				<Icon name="sparkles" size={ 14 } color="blue" className="mt-0.5 shrink-0" />
				<p className="text-xs text-text-black leading-relaxed">{ step.message }</p>
			</div>
			{ step.href && step.button && (
				<a
					href={ step.href }
					className="inline-flex items-center justify-center self-start rounded-md border border-blue-600 bg-white px-3 py-1.5 text-xs font-medium text-blue-700 hover:bg-blue-50 transition-colors"
				>
					{ step.button }
				</a>
			) }
		</div>
	);
};
