import type { Meta, StoryObj } from '@storybook/react-vite';
import GoalsBlockNotice from './GoalsBlockNotice';
import { getGoalsBlockNotice } from './getGoalsBlockNotice';
import type { Goal } from '@/components/Goals/goalHelpers';

/**
 * A goal for the stories, complete unless the overrides say otherwise.
 *
 * @param {Partial<Goal>} overrides Fields to change.
 * @return {Goal} The goal.
 */
const makeGoal = ( overrides: Partial<Goal> = {}): Goal => ({
	id: 1,
	title: 'Click Purchase',
	status: 'active',
	type: 'clicks',
	conversion_metric: 'visitors',
	selector: '#purchase',
	hook: '',
	specific_page: '',
	page_or_website: 'website',
	date_created: 0,
	...overrides
});

/**
 * Placeholder Today and Total tiles, so the overlay is seen where the dashboard shows it.
 *
 * @param {Object} props       Component props.
 * @param {string} props.label Tile label.
 * @return {JSX.Element} The tile.
 */
const Tile = ({ label }: { label: string }): JSX.Element => (
	<div className="flex flex-col items-center rounded-md bg-white py-4 text-center">
		<span className="text-2xl font-extrabold">-</span>
		<span className="text-xs">{label}</span>
	</div>
);

const meta = {
	title: 'Dashboard/GoalsBlockNotice',
	component: GoalsBlockNotice,
	parameters: {
		route: '/',
		docs: {
			description: {
				component:
					'Why the dashboard Goals block counts no conversions, laid over the Today and Total tiles so the block keeps its height. The parent computes the notice with `getGoalsBlockNotice()` and makes the tiles `inert` while it shows.'
			}
		}
	},
	decorators: [
		( Story, context ) => (
			<div style={{ maxWidth: context.parameters.tileRowWidth ?? 384 }} className="relative grid w-full grid-cols-2 gap-4 bg-yellow-50 px-2.5 py-5 md:px-6">
				<div className="contents" inert="">
					<Tile label="Today" />
					<Tile label="Total" />
				</div>
				<Story />
			</div>
		)
	]
} satisfies Meta<typeof GoalsBlockNotice>;

export default meta;
type Story = StoryObj<typeof meta>;

/**
 * The notice for the given goals, which these goals always produce.
 *
 * @param {Goal[]}          goals  All goals.
 * @param {string | number} goalId Selected goal id, or 'all'.
 * @return {ReturnType<typeof getGoalsBlockNotice>} The notice.
 */
const noticeFor = ( goals: Goal[], goalId: string | number ) => getGoalsBlockNotice( goals, goalId )!; // eslint-disable-line @typescript-eslint/no-non-null-assertion

export const NoGoals: Story = {
	args: { notice: noticeFor([], 'all' ), hasGoals: false }
};

export const NoActiveGoals: Story = {
	args: { notice: noticeFor([ makeGoal({ status: 'inactive' }) ], 'all' ), hasGoals: true }
};

export const PausedGoal: Story = {
	args: { notice: noticeFor([ makeGoal({ status: 'inactive' }) ], 1 ), hasGoals: true }
};

export const UnfinishedGoal: Story = {
	args: { notice: noticeFor([ makeGoal({ selector: '' }) ], 1 ), hasGoals: true }
};

// The narrowest dashboard column, where the card text wraps the most.
export const NarrowColumn: Story = {
	args: { notice: noticeFor([ makeGoal({ status: 'inactive' }) ], 'all' ), hasGoals: true },
	parameters: { tileRowWidth: 260 }
};
