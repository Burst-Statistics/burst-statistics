import { __, sprintf } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Eyebrow from '../Visuals/Eyebrow';
import Headline from '../Visuals/Headline';
import Rise from '../Visuals/Rise';
import { formatInt, formatMoney, formatShare } from '../yirFormat';
import { enterDelay } from '../yirThemes';
import type { YirComparison, YirStory } from '../types';

interface Row {
	label: string;
	comparison: YirComparison;
	format: ( value: number ) => string;
}

/**
 * A change as "+25%" or "−10%".
 *
 * @param change A fraction, 0.25 is up 25%.
 */
const signed = ( change: number ): string => `${0 <= change ? '+' : '−'}${formatShare( Math.abs( change ) )}`;

/**
 * This year against last year, metric by metric.
 */
// fallow-ignore-next-line complexity
const YoyCard = ({ story }: { story: YirStory }) => {
	const yoy = story.sections.yoy;
	if ( ! yoy || null === yoy.visitors.change ) {
		return null;
	}
	const currency = story.sections.sales?.currency ?? '';
	const rows: Row[] = [
		{ label: __( 'Visitors', 'burst-statistics' ), comparison: yoy.visitors, format: formatInt },
		{ label: __( 'Pageviews', 'burst-statistics' ), comparison: yoy.pageviews, format: formatInt }
	];
	if ( yoy.orders ) {
		rows.push({ label: __( 'Orders', 'burst-statistics' ), comparison: yoy.orders, format: formatInt });
	}
	if ( yoy.revenue ) {
		rows.push({ label: __( 'Sales', 'burst-statistics' ), comparison: yoy.revenue, format: ( value ) => formatMoney( value, currency ) });
	}
	const isUp = 0 <= yoy.visitors.change;
	return (
		<CardLayout
			copy={
				<>

					{/* translators: %d is last year, e.g. 2025. */}
					<Eyebrow step={0} text={sprintf( __( 'Compared with %d', 'burst-statistics' ), yoy.year )} />
					<Headline
						size="md"
						step={1}
						lines={[
							signed( yoy.visitors.change ),
							isUp ? __( 'more visitors.', 'burst-statistics' ) : __( 'fewer visitors.', 'burst-statistics' )
						]}
					/>
				</>
			}
			visual={
				<div className="grid gap-5">
					{rows.map( ( row, index ) => {
						const max = Math.max( row.comparison.now, row.comparison.prev, 1 );
						return (
							<Rise key={row.label} step={3 + index}>
								<div className="mb-2 flex items-baseline justify-between gap-4">
									<span className="text-lg font-bold text-(--yir-fg)">{row.label}</span>
									{null !== row.comparison.change && (
										<span className="font-bold tabular-nums text-(--yir-accent)">{signed( row.comparison.change )}</span>
									)}
								</div>
								{[ { value: row.comparison.prev, year: yoy.year, isNow: false }, { value: row.comparison.now, year: story.year, isNow: true } ].map( ( bar ) => (
									<div key={bar.year} className="mt-1.5 grid grid-cols-[3.5em_1fr_auto] items-center gap-3 text-sm text-(--yir-soft)">
										<span className="tabular-nums">{bar.year}</span>
										<span className="h-2.5 overflow-hidden rounded-full bg-(--yir-line)">
											<b
												className={`block h-full origin-left rounded-full animate-yir-grow motion-reduce:animate-none ${bar.isNow ? 'bg-(--yir-accent)' : 'bg-(--yir-soft)'}`}
												style={{ width: `${( ( bar.value / max ) * 100 ).toFixed( 1 )}%`, ...enterDelay( 4 + index ) }}
											/>
										</span>
										<span className="tabular-nums text-(--yir-fg)">{row.format( bar.value )}</span>
									</div>
								) )}
							</Rise>
						);
					})}
				</div>
			}
		/>
	);
};

export default YoyCard;
