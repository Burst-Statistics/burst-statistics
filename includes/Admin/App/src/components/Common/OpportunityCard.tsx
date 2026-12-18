import { useState } from 'react';
import { __ } from '@wordpress/i18n';
import Icon from '@/utils/Icon';
import OpportunityCardDetails from '@/components/Common/OpportunityCardDetails';
import {
	getOpportunitySource,
	type OpportunityItem,
	type OpportunitySource
} from '@/utils/opportunities';

interface OpportunityCardProps {
	item: OpportunityItem;
	defaultExpanded?: boolean;
	showBadge?: boolean;
	canManage?: boolean;
	isBusy?: boolean;
	onDismiss: ( item: OpportunityItem ) => void;
	onSnooze: ( item: OpportunityItem ) => void;
}

const PRIORITY_STYLES: Record<string, { icon: string; badgeClass: string }> = {
	critical: {
		icon: 'zap',
		badgeClass: 'bg-red'
	},
	recommended: {
		icon: 'bulb',
		badgeClass: 'bg-blue'
	},
	opportunity: {
		icon: 'sun',
		badgeClass: 'bg-green'
	}
};

const renderSourceBadge = ( showBadge: boolean, source: OpportunitySource ) => {
	if ( ! showBadge ) {
		return null;
	}

	if ( 'ai' === source ) {
		return (
			<span className="inline-flex items-center gap-1 rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-medium text-green-700">
				<Icon
					name="sparkles"
					size={12}
					className="text-green-700"
				/>
				{__( 'AI', 'burst-statistics' )}
			</span>
		);
	}

	return (
		<span className="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-text-gray">
			{__( 'Sales', 'burst-statistics' )}
		</span>
	);
};

/**
 * Expandable insight card used for Overview opportunities and Sales quick wins.
 */
const OpportunityCard: React.FC<OpportunityCardProps> = ({
	item,
	defaultExpanded = false,
	showBadge = true,
	canManage,
	isBusy = false,
	onDismiss,
	onSnooze
}) => {
	const [ isExpanded, setIsExpanded ] = useState<boolean>( defaultExpanded );
	const priority = PRIORITY_STYLES[ item.type ] || PRIORITY_STYLES.recommended;
	const source = getOpportunitySource( item );

	return (
		<div
			className="rounded-md border border-gray-200 bg-white shadow-xs transition-colors"
			data-opportunity-key={item.key}
			data-opportunity-source={source}
		>
			<button
				type="button"
				aria-expanded={isExpanded}
				onClick={() => setIsExpanded( ( prev ) => ! prev )}
				className="flex w-full cursor-pointer items-center justify-between gap-3 p-3.5 text-left"
			>
				<span className="flex min-w-0 items-center gap-3">
					<span
						className={`flex h-7 w-7 shrink-0 items-center justify-center rounded-full ${priority.badgeClass}`}
					>
						<Icon
							name={priority.icon}
							size={14}
							className="text-text-white"
						/>
					</span>

					<span className="truncate text-sm font-semibold text-text-black">
						{item.title}
					</span>
				</span>

				<span className="flex shrink-0 items-center gap-2.5">
					{renderSourceBadge( showBadge, source )}

					<Icon
						name={isExpanded ? 'chevron-up' : 'chevron-down'}
						size={16}
						className="text-text-gray"
					/>
				</span>
			</button>

			{isExpanded && (
				<OpportunityCardDetails
					item={item}
					canManage={canManage}
					isBusy={isBusy}
					onDismiss={onDismiss}
					onSnooze={onSnooze}
				/>
			)}
		</div>
	);
};

export default OpportunityCard;
