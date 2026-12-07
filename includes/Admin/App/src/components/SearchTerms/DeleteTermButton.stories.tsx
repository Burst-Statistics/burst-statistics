import type { Meta, StoryObj } from '@storybook/react-vite';
import { BurstToastContainer } from '@/components/Common/Toast/ToastContainer';
import DeleteTermButton from './DeleteTermButton';

const meta = {
	title: 'Search terms/Delete term button',
	component: DeleteTermButton,
	args: { term: 'zzq7f3a' },
	parameters: {
		docs: {
			description: {
				component:
					'Row action of the expanded website searches table. Shows on row hover and keyboard focus, and always on touch screens. Deleting shows a toast with Undo for 6 seconds.'
			}
		}
	},
	decorators: [
		( Story ) => (
			<div className="burst-row-actions">
				<div className="rdt_TableRow flex items-center justify-between p-4">
					<span>zzq7f3a</span>
					<Story />
				</div>
				<BurstToastContainer />
			</div>
		)
	]
} satisfies Meta<typeof DeleteTermButton>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Default: Story = {};
