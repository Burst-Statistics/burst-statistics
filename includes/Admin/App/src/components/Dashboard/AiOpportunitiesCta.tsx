import { __ } from '@wordpress/i18n';
import { Link } from '@tanstack/react-router';
import Icon from '@/utils/Icon';
import { burst_get_website_url } from '@/utils/lib';

const AI_GUIDE_URL = burst_get_website_url(
	'guides/ask-burst-anything-setting-up-the-ai-chat-for-your-analytics',
	{ burst_source: 'opportunities-ai-cta' }
);

const LINK_CLASS_NAME = 'shrink-0 text-sm font-medium text-primary hover:underline';

interface AiOpportunitiesCtaProps {

	/** Whether an AI provider is connected, so only the weekly suggestions setting is left to switch on. */
	isProviderConnected: boolean;
}

/**
 * Dashed call-to-action shown at the bottom of Overview Opportunities until weekly AI suggestions run.
 *
 * Without an AI provider it links to the setup guide; with one it links to the setting that switches the suggestions on.
 */
const AiOpportunitiesCta = ({ isProviderConnected }: AiOpportunitiesCtaProps ): React.ReactElement => {
	return (
		<div
			className="flex items-center justify-between gap-3 rounded-md border border-dashed border-gray-300 px-3.5 py-2.5"
			data-testid="opportunities-ai-cta"
		>
			<div className="flex min-w-0 items-center gap-3">
				<span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-green-100">
					<Icon
						name="sparkles"
						size={16}
						className="text-green-700"
					/>
				</span>
				<p className="text-sm text-text-black">
					{isProviderConnected ?
						__( 'Switch on weekly improvement suggestions from your AI provider.', 'burst-statistics' ) :
						__( 'Get website improvement suggestions from your AI provider.', 'burst-statistics' )}
				</p>
			</div>

			{isProviderConnected ? (
				<Link
					to="/settings/$settingsId"
					params={{ settingsId: 'integrations' }}
					search={{ group: 'ai' }}
					className={LINK_CLASS_NAME}
				>
					{__( 'Open settings', 'burst-statistics' )}
				</Link>
			) : (
				<a
					href={AI_GUIDE_URL}
					target="_blank"
					rel="noopener noreferrer"
					className={LINK_CLASS_NAME}
				>
					{__( 'How it works', 'burst-statistics' )}
				</a>
			)}
		</div>
	);
};

export default AiOpportunitiesCta;
