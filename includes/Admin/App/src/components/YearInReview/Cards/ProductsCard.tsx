import { __, sprintf } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Eyebrow from '../Visuals/Eyebrow';
import Headline from '../Visuals/Headline';
import Line from '../Visuals/Line';
import ProductTile from '../Visuals/ProductTile';
import { formatInt, formatMoney } from '../yirFormat';
import { fill } from '../yirText';
import type { YirStory } from '../types';

/**
 * The product that earned most, and the one that sold most.
 */
// fallow-ignore-next-line complexity
const ProductsCard = ({ story }: { story: YirStory }) => {
	const sales = story.sections.sales;
	const earner = sales?.products.top_revenue;
	if ( ! sales || ! earner ) {
		return null;
	}
	const popular = sales.products.top_units;
	const isSame = ! popular || popular.title === earner.title;
	return (
		<CardLayout
			copy={
				<>
					<Eyebrow step={0} text={__( 'Stars of the shelf', 'burst-statistics' )} />
					<Headline size="sm" step={1} lines={[ earner.title ]} />
					<Line step={2}>
						{fill(

							// translators: %s is a number of units sold. Keep <revenue/> as it is.
							sprintf( __( 'Your top earner. <revenue/> from %s sold.', 'burst-statistics' ), formatInt( earner.units ) ),
							{ revenue: formatMoney( earner.revenue, sales.currency ) }
						)}
					</Line>
					{! isSame && popular && (
						<Line step={3} note>
							{fill(

								// translators: %s is a number of units sold. Keep <product/> as it is.
								sprintf( __( 'Your most popular item was <product/>. %s sold.', 'burst-statistics' ), formatInt( popular.units ) ),
								{ product: popular.title }
							)}
						</Line>
					)}
				</>
			}
			visual={
				<div className="grid grid-cols-2 gap-[clamp(14px,2.2vw,32px)]">
					<ProductTile step={4} product={earner} label={__( 'Top earner', 'burst-statistics' )} detail={formatMoney( earner.revenue, sales.currency )} />
					{! isSame && popular && (

						// translators: %s is a number of units.
						<ProductTile step={5} product={popular} label={__( 'Most sold', 'burst-statistics' )} detail={sprintf( __( '%s units', 'burst-statistics' ), formatInt( popular.units ) )} />
					)}
				</div>
			}
		/>
	);
};

export default ProductsCard;
