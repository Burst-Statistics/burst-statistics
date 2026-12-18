import { memo } from 'react';
import { Block } from '@/components/Blocks/Block';
import { BlockHeading } from '@/components/Blocks/BlockHeading';
import { BlockContent } from '@/components/Blocks/BlockContent';
import ErrorBoundary from '@/components/Common/ErrorBoundary';
import Field, { fieldComponents } from '@/components/Fields/Field';
import Overlay from '@/components/Common/Overlay';
import ButtonInput from '@/components/Inputs/ButtonInput';
import { __ } from '@wordpress/i18n';
import useLicenseData from '@/hooks/useLicenseData';
import clsx from 'clsx';

// fallow-ignore-next-line complexity
const SettingsGroupBlock = memo( ({ group, fields, control, isLastGroup, isShowingFooter = true }) => {
		const { isLicenseValid } = useLicenseData();

		// Filter out fields whose type is not registered, so they don't count toward
		// the "group has renderable fields" check (Field.jsx already logs a warning for them).
		const knownFields = fields.filter(
			( field ) => 'goals' === field.type || !! fieldComponents[field.type]
		);

		const className = clsx( 'p-0', isLastGroup && isShowingFooter ? 'rounded-b-none' : 'mb-5', 'license' === group.id ? '' : 'pb-4' );

		if ( 0 === knownFields.length ) {

			// When the entire group is hidden, log any unknown fields so tests and developers notice them.
			fields.forEach( ( field ) => {
				if ( 'goals' !== field.type && ! fieldComponents[field.type]) {
					// eslint-disable-next-line no-console
					console.log( `[Burst] Unknown field type "${ field.type }" for field "${ field.id }". The field will not be rendered.` );
				}
			});
			return null; // No fields to display
		}

    return (
      <Block feedbackId={`settings_${group.id}`} key={group.id} className={className} id={`burst-settings-group-${group.id}`}>
        {group.pro && ! isLicenseValid  && (
          <Overlay className='backdrop-blur-sm'>
            <div className='flex flex-col gap-4'>
              {/* A group with its own upgrade title shows only its own text. */}
              <h4>{group.pro.title || __( 'Get advanced features with Burst Pro', 'burst-statistics' )}</h4>
              <p>
                {! group.pro.title && __( 'This setting is exclusive to Pro users.', 'burst-statistics' )}
                {group.pro.text && ( ( group.pro.title ? '' : ' ' ) + group.pro.text )}
              </p>
              {group.pro.url && <ButtonInput className="text-center" target="_blank" link={{ to: group.pro.url }} btnVariant='primary' btnSize='small'>
                {__( 'Upgrade to Pro', 'burst-statistics' )}
              </ButtonInput>}
            </div>
            </Overlay>
        )}
        <BlockHeading title={group.title} className="burst-settings-group-block" />
        <BlockContent className={'p-0'}>
          {group.description && <p className="px-6 pb-2 text-base text-text-gray">{group.description}</p>}
          <div className="flex flex-wrap">
            {fields.map( ( field ) => (
              <ErrorBoundary key={field.id} fallback={'Could not load field'}>
                <Field
                  setting={field}
                  control={control}
                />
              </ErrorBoundary>
            ) )}
          </div>
        </BlockContent>
      </Block>
    );
  }
);

SettingsGroupBlock.displayName = 'SettingsGroupBlock';

export default SettingsGroupBlock;
