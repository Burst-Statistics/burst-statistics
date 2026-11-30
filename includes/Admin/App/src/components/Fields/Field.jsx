import { Controller } from 'react-hook-form';
import TextField from '../Fields/TextField';
import HiddenField from '../Fields/HiddenField';
import ErrorBoundary from '@/components/Common/ErrorBoundary';
import { __, sprintf } from '@wordpress/i18n';
import { memo, lazy, Suspense } from 'react';
import TextAreaField from './TextAreaField';
import IpBlockField from './IpBlockField';
import SwitchField from './SwitchField';
import ButtonControlField from './ButtonControlField';
import ReportingField from './ReportingField';
import CheckboxGroupField from './CheckboxGroupField';
import LicenseField from './LicenseField';
import SelectField from './SelectField';
import NumberField from './NumberField';
import ImagePickerField from './ImagePickerField';
import RestoreArchivesField from './RestoreArchivesField';
import RadioField from './RadioField';
import UploadField from './UploadField';
import ExportSettingsField from './ExportSettingsField';
import AnonymousUsageDataField from './AnonymousUsageDataField';
import ThemeToggleField from './ThemeToggleField';
import ColorPickerField from './ColorPickerField';
import CssField from './CssField';
import { EmailWysiwygField } from './Wysiwyg/WysiwygField';
import useLicenseData from '@/hooks/useLicenseData';
import { ReportLogsField } from '@/components/Fields/ReportLogsField';
import GoogleSearchConsoleField from './GoogleSearchConsoleField';
import IntegrationRowField from './IntegrationRowField';
import IntegrationsIntroField from './IntegrationsIntroField';
const SlackWebhookField = lazy( () => import( './SlackWebhookField' ) );
const ImportDataField = lazy( () => import( './ImportDataField' ) );
const ExportDataField = lazy( () => import( './ExportDataField' ) );
import AlertChannelsField from './AlertChannels/AlertChannelsField';
import EmailListField from './EmailListField';
const AICrawlerSettingsField = lazy( () => import( './AICrawlerSettingsField' ) );
import UptimeMonitoringField from './UptimeMonitoringField';
import { isChannelInUse } from './AlertChannels/alertSettings';
import { validateEmailList } from '@/utils/emailList';

export const fieldComponents = {
	text: TextField,
	number: NumberField,
	api: HiddenField,
	hidden: HiddenField,
	checkbox: SwitchField,
	textarea: TextAreaField,
	ip_blocklist: IpBlockField,
	button: ButtonControlField,
	email_reports: ReportingField,
	checkbox_group: CheckboxGroupField,
	license: LicenseField,
	select: SelectField,
	image_picker: ImagePickerField,
	restore_archives: RestoreArchivesField,
	import_data: ImportDataField,
	export_data: ExportDataField,
	radio: RadioField,
	upload: UploadField,
	export_settings: ExportSettingsField,
	report_logs: ReportLogsField,
	anonymous_usage_data: AnonymousUsageDataField,
	theme_toggle: ThemeToggleField,
	wysiwyg: EmailWysiwygField,
	color_picker: ColorPickerField,
	css: CssField,
	gsc_connect: GoogleSearchConsoleField,
	integration_row: IntegrationRowField,
	integrations_intro: IntegrationsIntroField,
	slack_webhook: SlackWebhookField,
	alert_channels: AlertChannelsField,
	email_list: EmailListField,
	ai_crawler_settings: AICrawlerSettingsField,
	uptime_monitoring: UptimeMonitoringField
};

// fallow-ignore-next-line complexity
const Field = memo( ({ setting, control, ...props }) => {
	const { isLicenseValid, tier } = useLicenseData();

	const FieldComponent = fieldComponents[setting.type];

	if ( ! FieldComponent ) {
		// eslint-disable-next-line no-console
		console.log( `[Burst] Unknown field type "${ setting.type }" for field "${ setting.id }". The field will not be rendered.` );
		return null;
	}

	// Custom validation for IP blocklist field
	// IPv4 + IPv6 validation + duplicate detection
	// fallow-ignore-next-line complexity
	const getCustomValidation = () => {
		if ( 'ip_blocklist' === setting.type ) {

			// Strict IPv4
			const ipv4Regex =
				/^((25[0-5]|2[0-4]\d|1?\d{1,2})\.){3}(25[0-5]|2[0-4]\d|1?\d{1,2})$/;

			// IPv6 (full, compressed, leading ::, trailing ::, and IPv4-mapped)
			// Note: This is intentionally broad but practical for UI validation.
			const ipv6Regex =
				/^((?:[0-9A-Fa-f]{1,4}:){7}[0-9A-Fa-f]{1,4}|(?:[0-9A-Fa-f]{1,4}:){1,7}:|:(?::[0-9A-Fa-f]{1,4}){1,7}|(?:[0-9A-Fa-f]{1,4}:){1,6}:[0-9A-Fa-f]{1,4}|(?:[0-9A-Fa-f]{1,4}:){1,5}(?::[0-9A-Fa-f]{1,4}){1,2}|(?:[0-9A-Fa-f]{1,4}:){1,4}(?::[0-9A-Fa-f]{1,4}){1,3}|(?:[0-9A-Fa-f]{1,4}:){1,3}(?::[0-9A-Fa-f]{1,4}){1,4}|(?:[0-9A-Fa-f]{1,4}:){1,2}(?::[0-9A-Fa-f]{1,4}){1,5}|[0-9A-Fa-f]{1,4}:(?:(?::[0-9A-Fa-f]{1,4}){1,6})|::(?:ffff(?::0{1,4})?:)?(?:(25[0-5]|2[0-4]\d|1?\d{1,2})\.){3}(25[0-5]|2[0-4]\d|1?\d{1,2}))$/;

			// Helper: is valid IP (v4 or v6)
			const isValidIp = ( ip ) => ipv4Regex.test( ip ) || ipv6Regex.test( ip );

			// Helper: normalize list input to clean lines
			const toLines = ( value ) =>
				value
					.replace( /\r\n/g, '\n' )
					.replace( /\r/g, '\n' )
					.split( '\n' )
					.map( ( s ) => s.trim() )
					.filter( ( s ) => '' !== s );

			// Helper: key for duplicate detection (case-insensitive for IPv6)
			const dupKey = ( ip ) => ip.toLowerCase();

			return {
				validate: {

					// Validate each line is IPv4 or IPv6
					validIps: ( value ) => {
						if ( ! value ) {
							return true;
						}

						const lines = toLines( value );

						if ( 0 === lines.length ) {
							return true;
						}

						const invalid = lines.filter( ( ip ) => ! isValidIp( ip ) );

						// Return true or an error string (react-hook-form compatible)
						return (
							0 === invalid.length ||
							__(
								'Invalid IP address format:',
								'burst-statistics'
							) + invalid.join( ', ' )
						);
					},

					// Check duplicates (case-insensitive to avoid IPv6 casing dupes)
					noDuplicates: ( value ) => {
						if ( ! value ) {
							return true;
						}

						const lines = toLines( value );
						if ( 0 === lines.length ) {
							return true;
						}

						/** @type {Record<string, number>} */
						const counts = {};
						lines.forEach( ( ip ) => {
							const key = dupKey( ip );
							counts[key] = ( counts[key] || 0 ) + 1;
						});

						const dups = Object.entries( counts )
							.filter( ([ , n ]) => 1 < n )
							.map( ([ k ]) => k );

						return (
							0 === dups.length ||
							__(
								'Duplicate IP addresses found:',
								'burst-statistics'
							) + dups.join( ', ' )
						);
					}
				}
			};
		}

		// Email list: valid, unique addresses. With required_when, at least one
		// address while a usable alert is switched on for that channel.
		if ( 'email_list' === setting.type ) {
			const requiredWhen = setting.required_when;
			return {

				// fallow-ignore-next-line complexity
				validate: ( value, formValues ) => {
					const isRequired = !! requiredWhen && (
						requiredWhen.channel ?
							isChannelInUse(
								formValues?.[ requiredWhen.field ],
								requiredWhen.rows || {},
								requiredWhen.channel,
								isLicenseValid,
								requiredWhen.defaults
							) :
							Boolean( formValues?.[ requiredWhen.field ])
					);
					return validateEmailList( value, {
						isRequired,
						requiredMessage: requiredWhen?.message
					});
				}
			};
		}

		// Uptime monitoring: require at least one recipient address when turned on.
		if ( 'uptime_monitoring' === setting.type ) {
			return {

				// fallow-ignore-next-line complexity
				validate: ( value, formValues ) => {
					if ( value ) {
						const emails = formValues?.uptime_email_recipients;
						if ( ! Array.isArray( emails ) || 0 === emails.length ) {
							return __( 'Add at least one address, or turn off uptime monitoring.', 'burst-statistics' );
						}
					}
					return true;
				}
			};
		}

		// Fallback to existing validation if present
		return setting.validation?.validate ?
			{ validate: setting.validation.validate } :
			{};
	};

	const validationRules = {
		...( setting.required && {
			required: {
				value: true,
				message:
					setting.requiredMessage ||
					__( 'This field is required', 'burst-statistics' )
			}
		}),
		...( setting.validation?.regex && {
			pattern: {

				// hardcoded regex, no user input used.
				value: new RegExp( setting.validation.regex ), // nosemgrep
				message:
					setting.validation.message ||
					__( 'Invalid format', 'burst-statistics' )
			}
		}),
		...getCustomValidation(),
		...( 'number' === setting.type &&
			setting.min !== undefined && {
				min: {
					value: setting.min,
					message: sprintf(
						__( 'Value must be at least %s', 'burst-statistics' ),
						setting.min
					)
				}
			}),
		...( 'number' === setting.type &&
			setting.max !== undefined && {
				max: {
					value: setting.max,
					message: sprintf(
						__( 'Value must be at most %s', 'burst-statistics' ),
						setting.max
					)
				}
			}),
		...( setting.minLength && { minLength: setting.minLength }),
		...( setting.maxLength && { maxLength: setting.maxLength }),

		// Validate these fields again when this one changes (e.g. recipients when an alert is switched on).
		...( setting.validation_deps && { deps: setting.validation_deps })
	};

	const isAgencyField = 'agency' === setting?.pro?.tier;
	const isDisabledByTier = isAgencyField && 'agency' !== tier;

	const conditionallyDisabled =
		setting.disabled ||
		( setting.pro && ! isLicenseValid ) ||
		isDisabledByTier ||
		props.settingsIsUpdating;

	return (
		<ErrorBoundary>
			<Controller
				name={setting.id}
				control={control}
				rules={validationRules}
				defaultValue={( setting.value !== undefined && '' !== setting.value ) ? setting.value : setting.default}
				render={({ field, fieldState }) => (
					<Suspense fallback={null}>
						<FieldComponent
							field={field}
							fieldState={fieldState}
							control={control}
							required={setting.required}
							label={setting.label || setting.id}
							disabled={conditionallyDisabled}
							context={setting.context}
							help={setting.help}
							options={setting.options}
							setting={setting}
							recommended={setting.recommended}
							pro={setting.pro}
							{...props}
						/>
					</Suspense>
				)}
			/>
		</ErrorBoundary>
	);
});

Field.displayName = 'Field';

export default Field;
