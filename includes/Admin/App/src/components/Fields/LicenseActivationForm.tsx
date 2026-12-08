import { __ } from '@wordpress/i18n';
import ButtonInput from '@/components/Inputs/ButtonInput';
import TextInput from '@/components/Inputs/TextInput';
import Icon from '@/utils/Icon';
import Hyperlink from '@/utils/Hyperlink';
import { burst_get_website_url } from '@/utils/lib';

/**
 * Props interface for the LicenseActivationForm component.
 */
interface LicenseActivationFormProps {
	licenseKey: string;
	onLicenseKeyChange: ( value: string ) => void;
	onActivate: () => void;
	isLicenseMutationPending: boolean;
	fieldName: string;
	errorMessage?: string;

	/** A link shown with the error, for an error the user solves elsewhere. */
	errorAction?: { label: string; url: string };
	scope?: 'site' | 'network';
	websiteUrl?: typeof burst_get_website_url;
}

const LABELS = {
	site: {
		title: __( 'Activate Burst Pro', 'burst-statistics' ),
		input: __( 'License key', 'burst-statistics' ),
		button: __( 'Activate license', 'burst-statistics' )
	},
	network: {
		title: __( 'Activate Burst Pro network-wide', 'burst-statistics' ),
		input: __( 'Agency license key', 'burst-statistics' ),
		button: __( 'Activate network license', 'burst-statistics' )
	}
};

/**
 * LicenseActivationForm component displays the license key input and activation button.
 */
const LicenseActivationForm: React.FC<LicenseActivationFormProps> = ({
	licenseKey,
	onLicenseKeyChange,
	onActivate,
	isLicenseMutationPending,
	fieldName,
	errorMessage,
	errorAction,
	scope = 'site',
	websiteUrl = burst_get_website_url
}) => {
	const labels = LABELS[scope];
	return (
		<div className="w-full p-6 border-b border-gray-300">
			<h2 className="text-xl font-semibold text-text-black mb-4">
				{labels.title}
			</h2>

			<div className="flex flex-col gap-3">
				<TextInput
					id={fieldName}
					aria-label={labels.input}
					type="password"
					placeholder={__( 'Enter your license key here', 'burst-statistics' )}
					value={licenseKey}
					onChange={( e ) => onLicenseKeyChange( e.target.value )}
					disabled={isLicenseMutationPending}
					className="w-full"
				/>

				{/* Inline error display. */}
				{errorMessage && (
					<p role="alert" className="text-sm text-red">
						{errorMessage}
						{errorAction && (
							<>
								{' '}
								<a className="underline" href={errorAction.url} target="_blank" rel="noopener noreferrer">{errorAction.label}</a>
							</>
						)}
					</p>
				)}

				<div className="flex items-center gap-2">
					<ButtonInput
						btnVariant="primary"
						onClick={onActivate}
						disabled={isLicenseMutationPending || ! licenseKey}
					>
						{labels.button}
					</ButtonInput>
					{isLicenseMutationPending && <Icon name="loading" size={20} />}
				</div>

				<p className="text-sm text-text-gray">
					{__(
						'Activating your license gives you automatic updates and support.',
						'burst-statistics'
					)}{' '}
					<Hyperlink
						className="underline text-sm text-text-gray"
						url={websiteUrl( 'account', {
							utm_source: 'license-activation',
							utm_content: 'find-license-key'
						})}
						target="_blank"
						rel="noopener noreferrer"
						text={__(
							'Find your license key in %syour account%s.',
							'burst-statistics'
						)}
					/>{' '}
					<Hyperlink
						className="underline text-sm text-text-gray"
						url={websiteUrl( 'how-to-install-burst-pro', {
							utm_source: 'license-activation',
							utm_content: 'installation-guide'
						})}
						target="_blank"
						rel="noopener noreferrer"
						text={__(
							'Having trouble? %sCheck our installation guide%s.',
							'burst-statistics'
						)}
					/>{' '}
					<Hyperlink
						className="underline text-sm text-text-gray"
						url={websiteUrl( 'support', {
							utm_source: 'license-activation',
							utm_content: 'support-ticket'
						})}
						target="_blank"
						rel="noopener noreferrer"
						text={__(
							'If that does not help, please %sopen a support ticket%s so we can help you out!',
							'burst-statistics'
						)}
					/>
				</p>
			</div>
		</div>
	);
};

export default LicenseActivationForm;
