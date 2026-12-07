import { __, sprintf } from '@wordpress/i18n';
import type { AICrawlerLogUploadProgress } from '@/hooks/useAICrawlerData';

/**
 * Label of a running log upload: the phase and how far it got.
 *
 * @param props          Component props.
 * @param props.progress Progress so far, or null before the first report.
 * @return Label text.
 */
const AICrawlerUploadProgressLabel = ({ progress }: { progress: AICrawlerLogUploadProgress | null }) => {
	if ( null === progress ) {
		return <>{ __( 'Uploading…', 'burst-statistics' ) }</>;
	}
	if ( 'unpack' === progress.phase ) {

		// The unpacked size of a .gz file is not known in advance, so this phase has no percentage.
		return <>{ __( 'Unpacking the log…', 'burst-statistics' ) }</>;
	}
	if ( 'upload' === progress.phase ) {
		return (
			<>
				{ sprintf(

					/* translators: %d: percentage of the file uploaded */
					__( 'Uploading… %d%%', 'burst-statistics' ),
					progress.percentage
				) }
			</>
		);
	}
	return (
		<>
			{ sprintf(

				/* translators: %d: percentage of the log counted */
				__( 'Counting crawler visits… %d%%', 'burst-statistics' ),
				progress.percentage
			) }
		</>
	);
};

export default AICrawlerUploadProgressLabel;
