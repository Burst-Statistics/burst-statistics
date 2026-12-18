import type { Meta, StoryObj } from '@storybook/react-vite';
import SpamSpikeSuggestionBanner from './SpamSpikeSuggestionBanner';

const meta = {
	title: 'Fields/Spam spike suggestion banner',
	component: SpamSpikeSuggestionBanner,
	args: {
		suggestion: {
			browser: 'Chrome',
			browser_version: '153.0.0.0',
			suggested_rule: 'burst-browser:Chrome/153.0.0.0',
			sessions: 1240,
			share_percent: 62,
			recommend_preset: ''
		},
		currentRulesValue: '',
		onAddRule: () => {},
		onDismiss: () => {}
	}
} satisfies Meta<typeof SpamSpikeSuggestionBanner>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Default: Story = {};

export const AncientBrowserRecommendation: Story = {
	args: {
		suggestion: {
			browser: 'Chrome',
			browser_version: '89.0.4389.82',
			suggested_rule: 'burst-browser:Chrome/89.0.4389.82',
			sessions: 410,
			share_percent: 44,
			recommend_preset: 'ancient_browsers'
		}
	}
};

export const RuleAlreadyAdded: Story = {
	args: {
		currentRulesValue: 'burst-browser:Chrome/153.0.0.0'
	}
};
