import type { Meta, StoryObj } from '@storybook/react-vite';
import { SettingsPageStory } from '../../../.storybook/SettingsPageStory';
import { SETTINGS_FIELDS } from '../../../.storybook/fixtures/settingsPages';
import type { SettingsField } from '../../../.storybook/fixtures/settingsPages';
import { fieldComponents } from './Field';

/**
 * Field definition from the fixtures, by id, with optional overrides.
 *
 * @param id        Field id from `config/fields.php`.
 * @param overrides Properties to change for this story.
 * @return The field definition.
 */
const fixture = ( id: string, overrides: SettingsField = {}): SettingsField => ({
	...( SETTINGS_FIELDS.find( ( field ) => field.id === id ) as SettingsField ),
	...overrides
});

interface FieldStoryProps {
	field: SettingsField;
	value?: unknown;
	validateOnMount?: boolean;
}

/**
 * One field in its own settings group, rendered through the real `Field`.
 *
 * @param props Story props.
 * @return The rendered field.
 */
const FieldStory = ({ field, value, validateOnMount = false }: FieldStoryProps ) => (
	<SettingsPageStory
		page={{ id: 'story', title: '', groups: [ { id: 'story', title: 'Settings group' } ] }}
		fields={[ { ...field, menu_id: 'story', group_id: 'story' } ]}
		values={undefined === value ? {} : { [ field.id ]: value }}
		validateOnMount={validateOnMount}
	/>
);

const meta = {
	title: 'Fields/Field types',
	component: FieldStory,
	parameters: {
		docs: {
			description: {
				component:
					'Every field type from `fieldComponents` in `Field.jsx`, rendered through the real `Field` and `react-hook-form`, so validation and Pro locks behave as in the plugin. Error stories run validation on mount. Not covered here: `license`, `hidden`/`api`, and fields that show server data (`restore_archives`, `import_data`, `export_data`, `email_reports`, `report_logs`, `gsc_connect`, integrations, AI crawlers).'
			}
		}
	}
} satisfies Meta<typeof FieldStory>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Switch: Story = { args: { field: fixture( 'enable_turbo_mode' ) } };

export const SwitchRecommended: Story = {
	name: 'Switch, recommended',
	args: { field: fixture( 'enable_turbo_mode', { recommended: true }) }
};

export const SwitchPro: Story = {
	name: 'Switch, Pro',
	args: { field: fixture( 'track_external_links' ) }
};

export const SwitchDisabled: Story = {
	name: 'Switch, disabled',
	args: { field: fixture( 'ghost_mode', { disabled: true, react_conditions: undefined }) }
};

export const Text: Story = {
	args: {
		field: {
			id: 'text_field',
			type: 'text',
			label: 'Text field',
			context: 'Context text explains what happens when this changes.',
			default: ''
		}
	}
};

export const TextRequired: Story = {
	name: 'Text, required with error',
	args: {
		field: {
			id: 'text_field',
			type: 'text',
			label: 'Text field',
			required: true,
			default: ''
		},
		validateOnMount: true
	}
};

export const NumberField: Story = {
	name: 'Number',
	args: { field: fixture( 'archive_after_months', { react_conditions: undefined }) }
};

export const NumberError: Story = {
	name: 'Number, below minimum',
	args: { field: fixture( 'archive_after_months', { react_conditions: undefined }), value: 6, validateOnMount: true }
};

export const TextArea: Story = { args: { field: fixture( 'custom_block_rules' ) } };

export const IpBlocklist: Story = {
	name: 'IP blocklist',
	args: { field: fixture( 'ip_blocklist' ), value: '192.168.1.1\n2001:db8::1' }
};

export const IpBlocklistError: Story = {
	name: 'IP blocklist, invalid',
	args: { field: fixture( 'ip_blocklist' ), value: '192.168.1.1\n999.1.1.1\n192.168.1.1', validateOnMount: true }
};

export const Select: Story = { args: { field: fixture( 'archive_data' ) } };

export const RadioPrivacy: Story = {
	name: 'Radio, privacy levels',
	args: { field: fixture( 'privacy_level' ) }
};

export const RadioWithPro: Story = {
	name: 'Radio, Pro option',
	args: { field: fixture( 'default_report_channels' ) }
};

export const CheckboxGroup: Story = {
	args: { field: fixture( 'user_role_blocklist' ), value: [ 'administrator' ] }
};

export const Button: Story = { args: { field: fixture( 'reset' ) } };

export const EmailList: Story = { args: { field: fixture( 'alert_email_recipients' ) } };

export const EmailListError: Story = {
	name: 'Email list, empty while email alerts are on',
	args: { field: fixture( 'alert_email_recipients' ), value: [], validateOnMount: true }
};

export const AlertChannels: Story = { args: { field: fixture( 'alerts' ) } };

export const SlackWebhook: Story = { args: { field: fixture( 'slack_webhook_url' ) } };

export const Upload: Story = { args: { field: fixture( 'import_settings' ) } };

export const ExportSettings: Story = { args: { field: fixture( 'export_settings' ) } };

export const ColorPicker: Story = { args: { field: fixture( 'brand_color' ) } };

export const Css: Story = {
	name: 'CSS',
	args: { field: fixture( 'custom_css' ), value: '.burst-report-hero {\n\tpadding: 32px;\n}' }
};

export const ImagePicker: Story = { args: { field: fixture( 'logo_attachment_id' ) } };

export const ThemeToggle: Story = {
	args: { field: { id: 'theme', type: 'theme_toggle', label: 'Theme', default: 'light' } }
};

export const Wysiwyg: Story = {
	args: { field: fixture( 'email_introduction', { react_conditions: undefined }) }
};

/** Keeps this file honest: lists field types that have no story yet. */
export const Coverage: Story = {
	args: { field: {} },
	render: () => {
		const covered = new Set([
			'theme_toggle', 'checkbox', 'text', 'number', 'textarea', 'ip_blocklist', 'select', 'radio',
			'checkbox_group', 'button', 'email_list', 'alert_channels', 'slack_webhook',
			'upload', 'export_settings', 'color_picker', 'css', 'image_picker', 'wysiwyg'
		]);
		const missing = Object.keys( fieldComponents ).filter( ( type ) => ! covered.has( type ) );
		return (
			<div className="max-w-xl text-base">
				<p className="mb-2 font-semibold">Field types without a story</p>
				<ul className="list-disc pl-5 text-text-gray">
					{missing.map( ( type ) => <li key={type}><code>{type}</code></li> )}
				</ul>
			</div>
		);
	}
};
