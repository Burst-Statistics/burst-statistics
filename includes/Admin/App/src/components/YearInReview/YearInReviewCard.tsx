import IntroCard from './Cards/IntroCard';
import VisitorsCard from './Cards/VisitorsCard';
import AttentionCard from './Cards/AttentionCard';
import PeakCard from './Cards/PeakCard';
import PagesCard from './Cards/PagesCard';
import SourcesCard from './Cards/SourcesCard';
import RevenueCard from './Cards/RevenueCard';
import SalesDayCard from './Cards/SalesDayCard';
import ProductsCard from './Cards/ProductsCard';
import ConvertsCard from './Cards/ConvertsCard';
import GoalsCard from './Cards/GoalsCard';
import WorldCard from './Cards/WorldCard';
import RhythmCard from './Cards/RhythmCard';
import LoyaltyCard from './Cards/LoyaltyCard';
import YoyCard from './Cards/YoyCard';
import PersonaCard from './Cards/PersonaCard';
import UpgradeCard from './Cards/UpgradeCard';
import OutroCard from './Cards/OutroCard';
import type { YirCardId, YirStory } from './types';

interface YearInReviewCardProps {
	id: YirCardId;
	story: YirStory;
	onReplay: () => void;
	onClose?: () => void;
}

/**
 * The card for each id. The outro also needs the replay and close actions.
 */
const CARDS: Record<Exclude<YirCardId, 'outro'>, ( props: { story: YirStory }) => JSX.Element | null> = {
	intro: IntroCard,
	visitors: VisitorsCard,
	attention: AttentionCard,
	peak: PeakCard,
	pages: PagesCard,
	sources: SourcesCard,
	revenue: RevenueCard,
	sales_day: SalesDayCard,
	products: ProductsCard,
	converts: ConvertsCard,
	goals: GoalsCard,
	world: WorldCard,
	rhythm: RhythmCard,
	loyalty: LoyaltyCard,
	yoy: YoyCard,
	persona: PersonaCard,
	upgrade: UpgradeCard
};

/**
 * The card with the given id.
 */
const YearInReviewCard = ({ id, story, onReplay, onClose }: YearInReviewCardProps ) => {
	if ( 'outro' === id ) {
		return <OutroCard story={story} onReplay={onReplay} onClose={onClose} />;
	}
	const Card = CARDS[id];
	return Card ? <Card story={story} /> : null;
};

export default YearInReviewCard;
