import { useNavigate } from '@tanstack/react-router';
import ButtonInput from '@/components/Inputs/ButtonInput';
import UpsellOverlay from '@/components/Upsell/UpsellOverlay';
import { useGoalWizardStore } from '@/store/goals/useGoalWizardStore';
import type { GoalsBlockNoticeContent } from './getGoalsBlockNotice';

interface GoalsBlockNoticeProps {

	// What to show, from getGoalsBlockNotice(). The parent computes it, because it also locks the tiles underneath.
	notice: GoalsBlockNoticeContent;

	// Without goals, the action opens the wizard for a new goal.
	hasGoals: boolean;
}

/**
 * Explains on the dashboard why goals are not counting, with a way to fix it.
 * Renders as an overlay, so the parent must be positioned (`relative`).
 *
 * @param {GoalsBlockNoticeProps} props Component props.
 * @return {JSX.Element} The notice.
 */
const GoalsBlockNotice = ({ notice, hasGoals }: GoalsBlockNoticeProps ): JSX.Element => {
	const navigate = useNavigate();
	const canManage = Boolean( window.burst_settings?.manage_burst_statistics );

	const handleAction = () => {
		const { openWizard } = useGoalWizardStore.getState();

		// Only a new goal or a specific goal needs the wizard; "Manage goals" just shows the list.
		if ( undefined !== notice.goalId ) {
			openWizard( notice.goalId, notice.step );
			navigate({ to: '/goals/$goalId', params: { goalId: String( notice.goalId ) } });
			return;
		}
		if ( ! hasGoals ) {
			openWizard();
		}
		navigate({ to: '/goals' });
	};

	// Laid over the Today and Total tiles, so the block keeps its height whether or not a notice shows.
	// UpsellOverlay skips a block heading by default (top-16); here it covers the tiles from their top edge.
	return (
		<UpsellOverlay
			className="top-0! flex items-center"
			containerClassName="w-full px-2.5 md:px-6"
			cardClassName="flex max-w-xs flex-col items-center gap-2 rounded-md border border-gray-300 bg-white px-4 py-3 text-center shadow-sm"
		>
			<p className="text-sm text-text-black">{notice.text}</p>
			{canManage && (
				<ButtonInput btnVariant="tertiary" size="sm" type="button" onClick={handleAction}>
					{notice.action}
				</ButtonInput>
			)}
		</UpsellOverlay>
	);
};

export default GoalsBlockNotice;
