import type { Meta, StoryObj } from '@storybook/react-vite';
import YearInReviewPlayer from './YearInReviewPlayer';
import { SAMPLE_FREE_STORY, SAMPLE_HOSTILE_STORY, SAMPLE_PRO_STORY } from './sampleStory';

const meta = {
	title: 'Year in review/Player',
	component: YearInReviewPlayer,
	parameters: {
		layout: 'fullscreen',
		docs: {
			description: {
				component:
					'The full-screen year in review. Cards appear only when their data says something true; use ← and → or click the right two thirds to move on, space to pause, Esc to close.'
			}
		}
	},
	args: { onClose: () => {} }
} satisfies Meta<typeof YearInReviewPlayer>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Pro: Story = { args: { story: SAMPLE_PRO_STORY } };

export const Free: Story = { args: { story: SAMPLE_FREE_STORY } };

/** Page titles, the site name and goal names that hold markup show as text. */
export const HostileNames: Story = { args: { story: SAMPLE_HOSTILE_STORY } };
