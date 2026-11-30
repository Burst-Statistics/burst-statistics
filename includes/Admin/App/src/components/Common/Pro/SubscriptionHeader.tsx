import useLicenseData from '@/hooks/useLicenseData';
import { __, _n, sprintf } from '@wordpress/i18n';
import Icon from '@/utils/Icon';
import { createInterpolateElement } from '@wordpress/element';

// fallow-ignore-next-line complexity
const SubscriptionHeader = () => {
	const {
		isPro,
		hasSubscriptionInfo,
		subscriptionStatus,
		isLicenseValid,
		trialRemainingDays,
		trialExpired,
		subscriptionExpiresTwoWeeks,
		licenseExpirationRemainingDays,
		licenseExpiresTwoWeeks,
		licenseInactive,
		isTrial
	} = useLicenseData();

	if ( ! isPro ) {
		return null;
	}
	if ( ! hasSubscriptionInfo ) {
		return null;
	}

	if ( 'active' === subscriptionStatus && ! subscriptionExpiresTwoWeeks ) {
		return null;
	}

	let showSubscriptionHeader = false;

	//defaults for trial.
	let iconColor = 'red';
	let bgColor = 'bg-red-100';
	let icon = 'warning-triangle';
	let text = createInterpolateElement(
		sprintf(
			__(
				'You\'re enjoying a full-featured trial with <highlight>%d days left.</highlight> It includes premium features from our higher tiers.',
				'burst-statistics'
			),
			trialRemainingDays
		),
		{
			highlight: <strong className="font-semibold text-green-800" />
		}
	);

	if ( isTrial ) {
		iconColor = 'green';
		bgColor = 'bg-green-100';
		icon = 'sprout';
		showSubscriptionHeader = true;
	} else if ( 'cancelled' === subscriptionStatus && trialExpired ) {

		//no subscription, and expiring within 2 weeks.
		text = __(
			'Your trial has ended. Upgrade now to reactivate premium features.',
			'burst-statistics'
		);
		showSubscriptionHeader = true;
	} else if ( 'cancelled' === subscriptionStatus && licenseExpiresTwoWeeks ) {

		//no subscription, and expiring within 2 weeks.
		text = createInterpolateElement(
			sprintf(

				/* translators: %d: number of days until the license expires. */
				_n(
					'Your license is <highlight>expiring in %d day.</highlight> Upgrade now to reactivate premium features.',
					'Your license is <highlight>expiring in %d days.</highlight> Upgrade now to reactivate premium features.',
					licenseExpirationRemainingDays,
					'burst-statistics'
				),
				licenseExpirationRemainingDays
			),
			{
				highlight: <strong className={'font-semibold'} />
			}
		);
		showSubscriptionHeader = true;
	} else if ( 'active' !== subscriptionStatus && ! isLicenseValid ) {

		//no subscription, and expired license.
		text = __(
			'Your license has expired. Upgrade now to reactivate premium features.',
			'burst-statistics'
		);
		showSubscriptionHeader = true;
	}

	//no subscription, and expired license.
	if ( licenseInactive ) {
		text = __(
			'Activate your license to access premium features.',
			'burst-statistics'
		);
		showSubscriptionHeader = true;
	}

	if ( showSubscriptionHeader ) {
		return (
			<div
				className={'flex border-b border-gray-200 animate-in fade-in slide-in-from-top-5 duration-500 ease-out fill-mode-both ' + bgColor}
			>
				<div className="mx-auto flex max-w-(--breakpoint-2xl) items-center justify-between gap-5 px-5 py-2.5">
					<div className="flex items-center gap-2.5 text-sm text-text-gray">
						<div
							className="flex items-center justify-center w-5 h-5 rounded-full bg-white border border-gray-100 animate-in zoom-in -spin-in-180 duration-600 delay-200 ease-out fill-mode-both"
						>
							<Icon
								color={iconColor}
								name={icon}
								size={14}
								strokeWidth={2}
							/>
						</div>
						<span>{text}</span>
					</div>
					<a
						href="https://burst-statistics.com/account"
						className="text-sm font-medium text-blue-600 hover:text-blue-700 underline hover:underline whitespace-nowrap"
					>
						{__( 'Manage subscription', 'burst-statistics' )}
					</a>
				</div>
			</div>
		);
	}

	return null;
};
export default SubscriptionHeader;
