import { __, _n, sprintf } from '@wordpress/i18n';
import { formatNumber } from '@/utils/formatting';
import type { AICrawlerLogUploadResult } from '@/hooks/useAICrawlerData';

/**
 * The sentence that says what an uploaded log added.
 *
 * @param result Ingest summary of the upload.
 * @return Translated sentence.
 */
const recordedMessage = ( result: AICrawlerLogUploadResult ): string => {
	if ( 0 < result.hits ) {
		return sprintf(

			/* translators: 1: bot requests count, 2: start date, 3: end date */
			__( 'Recorded %1$s AI crawler requests between %2$s and %3$s.', 'burst-statistics' ),
			formatNumber( result.hits, 0 ),
			result.min_date ?? '',
			result.max_date ?? ''
		);
	}
	if ( 0 < result.skipped ) {
		return __( 'This log was uploaded before, so no new requests were recorded.', 'burst-statistics' );
	}
	return __( 'No AI crawler requests were found in this log.', 'burst-statistics' );
};

/**
 * Text of a finished log upload: what was recorded and what an earlier upload already counted.
 *
 * @param props        Component props.
 * @param props.result Ingest summary of the upload.
 * @return Summary paragraphs.
 */
const AICrawlerUploadSummary = ({ result }: { result: AICrawlerLogUploadResult }) => (
	<>
		<p>{ recordedMessage( result ) }</p>
		{ 0 < result.hits && 0 < result.skipped && (
			<p>
				{ sprintf(

					/* translators: %s: number of requests that were skipped */
					_n(
						'Skipped %s request that an earlier upload already counted.',
						'Skipped %s requests that an earlier upload already counted.',
						result.skipped,
						'burst-statistics'
					),
					formatNumber( result.skipped, 0 )
				) }
			</p>
		) }
	</>
);

export default AICrawlerUploadSummary;
