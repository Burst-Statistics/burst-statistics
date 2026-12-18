import { __, _n, sprintf } from '@wordpress/i18n';
import ButtonInput from '@/components/Inputs/ButtonInput';
import Icon from '@/utils/Icon';
import { formatNumber } from '@/utils/formatting';
import { hasLine } from '@/utils/lineList';

interface SpamSpikeSuggestion {
	browser: string;
	browser_version: string;
	suggested_rule: string;
	sessions: number;
	share_percent: number;
	recommend_preset?: string;
}

interface SpamSpikeSuggestionBannerProps {
	suggestion: SpamSpikeSuggestion;
	currentRulesValue: string;
	onAddRule: ( rule: string ) => void;
	onDismiss: () => void;
	disabled?: boolean;
}

/**
 * Inline suggestion banner shown above Custom block rules when Burst detects
 * a concentrated bot-like browser/version wave.
 */
const SpamSpikeSuggestionBanner: React.FC<SpamSpikeSuggestionBannerProps> = ({
	suggestion,
	currentRulesValue,
	onAddRule,
	onDismiss,
	disabled = false
}) => {
	const alreadyAdded = hasLine( currentRulesValue, suggestion.suggested_rule );
	const browserLabel = `${suggestion.browser} ${suggestion.browser_version}`.trim();

	return (
		<div
			className="mb-3 rounded-md border border-amber-300 bg-amber-50 p-3.5 text-text-black dark:border-amber-700 dark:bg-amber-900/20"
			data-testid="burst-spam-spike-suggestion"
		>
			<div className="flex items-start gap-2.5">
				<Icon
					name="warning"
					color="orange"
					size={18}
					className="mt-0.5 shrink-0"
				/>
				<div className="flex-1 text-sm">
					<p className="font-semibold text-text-black">
						{sprintf(

							/* translators: %s is a browser name and version, e.g. Chrome 153.0.0.0. */
							__( 'Unusual traffic spike from %s', 'burst-statistics' ),
							browserLabel
						)}
					</p>
					<p className="mt-1 text-text-gray">
						{sprintf(

							/* translators: 1: session count, 2: share percentage of recent sessions. */
							_n(
								'%1$s session (%2$d%% of recent sessions) with bot-like engagement.',
								'%1$s sessions (%2$d%% of recent sessions) with bot-like engagement.',
								suggestion.sessions,
								'burst-statistics'
							),
							formatNumber( suggestion.sessions, 0, false ),
							suggestion.share_percent
						)}{' '}
						{suggestion.recommend_preset ?
							__( 'You can enable the ancient browsers preset above or add this rule below.', 'burst-statistics' ) :
							__( 'Add the rule below and save your settings to exclude future hits from this browser version.', 'burst-statistics' )}
					</p>
					<code className="mt-2 inline-block break-all rounded border border-gray-300 bg-white px-2 py-1 font-mono text-xs text-text-black dark:bg-gray-100">
						{suggestion.suggested_rule}
					</code>
					<div className="mt-2.5 flex flex-wrap items-center gap-2">
						<ButtonInput
							type="button"
							btnVariant="secondary"
							size="sm"
							disabled={disabled || alreadyAdded}
							onClick={() => onAddRule( suggestion.suggested_rule )}
						>
							{alreadyAdded ?
								__( 'Rule added. Click Save to apply.', 'burst-statistics' ) :
								__( 'Add suggested rule', 'burst-statistics' )}
						</ButtonInput>
						<ButtonInput
							type="button"
							btnVariant="tertiary"
							size="sm"
							disabled={disabled}
							onClick={onDismiss}
						>
							{__( 'Dismiss', 'burst-statistics' )}
						</ButtonInput>
					</div>
				</div>
			</div>
		</div>
	);
};

SpamSpikeSuggestionBanner.displayName = 'SpamSpikeSuggestionBanner';

export default SpamSpikeSuggestionBanner;
