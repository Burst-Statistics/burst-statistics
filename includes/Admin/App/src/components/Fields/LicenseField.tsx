import { forwardRef } from 'react';
import { __ } from '@wordpress/i18n';
import useLicenseData from '@/hooks/useLicenseData';
import { clsx } from 'clsx';
import LicenseActivationForm from './LicenseActivationForm';
import LicenseStatusCard from './LicenseStatusCard';

/**
 * Props interface for the LicenseField component.
 */
interface LicenseFieldProps {

	/** Field object from react-hook-form's Controller. */
	field: {
		name: string;
		value: string;
		onChange: ( value: string ) => void;
		onBlur: () => void;
		ref: React.Ref<HTMLInputElement>;
	};

	/** Additional CSS class names. */
	className?: string;

	/** Unique identifier for the field. */
	id?: string;

	/** Additional props. */
	[key: string]: any; // eslint-disable-line @typescript-eslint/no-explicit-any
}

/**
 * LicenseField component for managing license activation and status.
 *
 * This component renders based on the license status:
 * - Empty: Only shows LicenseActivationForm.
 * - Active: Only shows LicenseStatusCard.
 * - Inactive (deactivated/expired): Shows LicenseActivationForm + LicenseStatusCard.
 */
const LicenseField = forwardRef<HTMLInputElement, LicenseFieldProps>(

	// fallow-ignore-next-line complexity
	({ field, className, ...props }, ref ) => {

		// Use the custom license data hook.
		const {
			networkLicense,
			licenseNotices,
			licenseStatus,
			isFetching,
			isLicenseMutationPending,
			activateLicense,
			deactivateLicense,
			upgrades,
			tier,
			activationLimit,
			activationsLeft,
			licenseExpiresDate,
			licenseIsLifetime,
			subscriptionStatus,
			hasSubscriptionInfo,
			isTrial,
			trialRemainingDays,
			encryptedLicenseKey
		} = useLicenseData();

		const inputId = props.id || field.name;
		const isActive = 'valid' === licenseStatus;
		const isEmpty = '' === licenseStatus || 'empty' === licenseStatus;
		const isInactive = ! isActive && ! isEmpty;

		// Extract error message from notices for inline display.
		const errorMessage = licenseNotices.find(
			( notice ) => 'warning' === notice.icon
		)?.msg;

		/**
		 * Handle license activation.
		 */
		const handleActivate = () => {
			if ( field.value ) {
				activateLicense( field.name, field.value );
			}
		};

		/**
		 * Handle license deactivation.
		 */
		const handleDeactivate = () => {
			deactivateLicense();
		};

		if ( networkLicense?.managed ) {
			return (
				<div className={clsx( 'w-full p-6', className )} ref={ref}>
					<h2 className="mb-4 text-xl font-semibold text-text-black">{'valid' === licenseStatus ? __( 'License activated network-wide', 'burst-statistics' ) : __( 'Network license is not active', 'burst-statistics' )}</h2>
					<p className="mb-4 text-text-gray">{__( 'Your Burst Pro license is managed by the network administrator.', 'burst-statistics' )}</p>
					{networkLicense.canManage && networkLicense.url ? (
						<a className="text-blue underline" href={networkLicense.url}>{__( 'Manage network license', 'burst-statistics' )}</a>
					) : (
						<p>{__( 'Contact your network administrator to manage the license.', 'burst-statistics' )}</p>
					)}
				</div>
			);
		}

		return (
			<div className={clsx( 'w-full', className )} ref={ref}>
				{/* Show activation form when not active. */}
				{! isActive && (
					<LicenseActivationForm
						licenseKey={field.value}
						onLicenseKeyChange={field.onChange}
						onActivate={handleActivate}
						isLicenseMutationPending={isLicenseMutationPending}
						fieldName={inputId}
						errorMessage={! isFetching ? errorMessage : undefined}
					/>
				)}

				{/* Show status card when active OR when inactive (has license data but not active). */}
				{( isActive || isInactive ) && (
					<LicenseStatusCard
						tier={tier}
						activationLimit={activationLimit}
						activationsLeft={activationsLeft}
						expiresDate={licenseExpiresDate}
						isLifetime={licenseIsLifetime}
						isLicenseMutationPending={isLicenseMutationPending}
						onDeactivate={handleDeactivate}
						upgrades={upgrades}
						subscriptionStatus={subscriptionStatus}
						hasSubscriptionInfo={hasSubscriptionInfo}
						isTrial={isTrial}
						trialRemainingDays={trialRemainingDays}
						licenseStatus={licenseStatus}
						encryptedLicenseKey={encryptedLicenseKey}
					/>
				)}
			</div>
		);
	}
);

LicenseField.displayName = 'LicenseField';

export default LicenseField;

