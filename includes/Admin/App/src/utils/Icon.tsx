import { memo } from 'react';
import Tooltip from '../components/Common/Tooltip';
import {
	LucideProps,
	OctagonAlert,
	Percent,
	ShoppingCart,
	UserRoundCheck,
	UserRoundPlus,
	UserRoundX,
	TriangleAlert,
	Download,
	Zap,
	Lightbulb,
	MoveRight,
	Ellipsis,
	AlertCircle,
	AlertOctagon,
	AlertTriangle,
	Ban,
	Bell,
	Mail,
	Braces,
	Building,
	Banknote,
	Calendar,
	CalendarSync,
	CalendarX,
	Car,
	Check,
	CircleCheck,
	ChevronDown,
	ChevronLeft,
	ChevronRight,
	ChevronUp,
	ChevronsLeft,
	ChevronsRight,
	Circle,
	CircleDot,
	CircleOff,
	Clock,
	Cog,
	Copy,
	Cpu,
	Eye,
	ExternalLink,
	File,
	FileDown,
	FileText,
	FileX,
	Filter,
	Gem,
	Globe,
	Goal,
	Grid3x3,
	LayoutGrid,
	Hash,
	HelpCircle,
	Infinity,
	Layers,
	LineChart,
	Link,
	LoaderCircle,
	LogOut,
	MapPin,
	Megaphone,
	Minus,
	Monitor,
	Moon,
	Mouse,
	MousePointerClick,
	PanelTop,
	PieChart,
	Pin,
	PinOff,
	Plus,
	Radio,
	Receipt,
	RefreshCw,
	Search,
	Settings,
	Smartphone,
	SlidersHorizontal,
	Star,
	Sun,
	Tablet,
	Tag,
	Target,
	Trash,
	TrendingDown,
	TrendingUp,
	Trophy,
	User,
	UserCircle,
	Users,
	X,
	XCircle,
	Activity,
	Webhook,
	ArrowLeftRight,
	Earth,
	LogIn,
	CircleAlert,
	MapPinned,
	Milestone,
	Brain,
	Frown,
	Hourglass,
	Scale,
	LineSquiggle,
	PartyPopper,
	Sprout,
	ArrowDownUp,
	Upload,
	Pencil,
	GripVertical,
	Image,
	Settings2,
	Key,
	SlidersVertical,
	HardDrive,
	MessageCircle,
	MessageSquareText,
	Maximize2,
	Menu,
	Table2,
	ShieldCheck,
	Cookie,
	Shield,
	Fingerprint,
	Repeat,
	Plug,
	Sparkles,
	Code,
	Info,
	ArrowUp,
	ArrowDown,
	CloudOff,
	CircleDashed,
	Database
} from 'lucide-react';
import { clsx } from 'clsx';
import { ICON_COLORS, resolveFillColor, resolveIconColor } from './iconColor';

// Map existing icon names to Lucide icon components
const iconComponents = {
	'circle-open': Circle,
	bullet: Circle,
	image: Image,
	dot: Circle,
	circle: CircleOff,
	period: CircleDot,
	check: Check,
	'arrow-up': ArrowUp,
	'arrow-down': ArrowDown,
	'cloud-off': CloudOff,
	'circle-dashed': CircleDashed,
	database: Database,
	warning: AlertTriangle,
	error: AlertCircle,
	times: X,
	trophy: Trophy,
	frown: Frown,
	hourglass: Hourglass,
	scale: Scale,
	'circle-check': CircleCheck,
	'circle-times': XCircle,
	'chevron-up': ChevronUp,
	'chevron-down': ChevronDown,
	'chevron-right': ChevronRight,
	'chevron-left': ChevronLeft,
	'chevrons-left': ChevronsLeft,
	'chevrons-right': ChevronsRight,
	plus: Plus,
	minus: Minus,
	sync: RefreshCw,
	'sync-error': AlertOctagon,
	shortcode: Braces,
	file: FileText,
	'file-disabled': FileX,
	'file-download': FileDown,
	calendar: Calendar,
	'calendar-error': CalendarX,
	website: PanelTop,
	help: HelpCircle,
	cog: Cog,
	copy: Copy,
	trash: Trash,
	visitor: User,
	visitors: Users,
	'visitors-crowd': Users,
	time: Clock,
	pageviews: Eye,
	link: Link,
	referrer: Link,
	sessions: UserCircle,
	bounces: LogOut,
	bounced_sessions: LogOut,
	bounce_rate: LogOut,
	winner: Trophy,
	live: Activity,
	total: Infinity,
	graph: LineChart,
	conversion_rate: PieChart,
	goals: Goal,
	conversions: Goal,
	'goals-empty': CircleDot,
	filter: SlidersHorizontal,
	loading: LoaderCircle,
	'compare-arrows': ArrowLeftRight,
	desktop: Monitor,
	tablet: Tablet,
	mobile: Smartphone,
	other: Layers,
	mouse: Mouse,
	eye: Eye,
	page: File,
	hashtag: Hash,
	sun: Sun,
	moon: Moon,
	world: Earth,
	filters: Filter,
	referrers: ExternalLink,
	hook: Webhook,
	code: Code,
	info: Info,
	webhook: Webhook,
	'log-in': LogIn,
	'log-out': LogOut,
	alert: CircleAlert,
	search: Search,
	pin: Pin,
	'pin-off': PinOff,
	upload: Upload,
	plug: Plug,
	bell: Bell,
	notifications: Bell,
	mail: Mail,
	sparkles: Sparkles,

	// Filter icons from useFiltersStore
	bounce: LogOut,
	user: User,
	conversion: Target,
	parameters: Settings,
	campaign: Megaphone,
	source: Milestone,
	medium: Radio,
	term: Tag,
	content: FileText,
	location: MapPin,
	city: Building,
	'operating-system': Monitor,
	browser: Globe,

	// Filter category icons
	traffic: Car,
	behavior: Brain,
	reading_engagement_score: Brain,
	technology: Cpu,

	// Star icons
	'star-filled': Star,
	'star-outline': Star,
	cookie: Cookie,
	security: Shield,
	shield: Shield,
	fingerprint: Fingerprint,
	repeat: Repeat,
	'map-pinned': MapPinned,

	// Additional icons
	empty: CircleOff,
	grid: Grid3x3,
	'layout-grid': LayoutGrid,
	'user-check': UserRoundCheck,
	'user-plus': UserRoundPlus,
	'user-x': UserRoundX,
	'line-squiggle': LineSquiggle,
	'shopping-cart': ShoppingCart,
	'party-popper': PartyPopper,
	'error-octagon': OctagonAlert,
	'warning-triangle': TriangleAlert,
	percent: Percent,
	sprout: Sprout,
	zap: Zap,
	bulb: Lightbulb,
	'right-arrow': MoveRight,
	ellipsis: Ellipsis,
	download: Download,
	ban: Ban,
	'external-link': ExternalLink,
	'arrow-down-up': ArrowDownUp,
	pencil: Pencil,
	'grip-vertical': GripVertical,
	'move-right': MoveRight,
	preferences: Settings2,
	key: Key,
	'sliders-vertical': SlidersVertical,
	'hard-drive': HardDrive,
	chat: MessageCircle,
	feedback: MessageSquareText,
	expand: Maximize2,
	menu: Menu,
	close: X,
	x: X,
	'file-text': FileText,
	'rotate-cw': RefreshCw,
	'refresh-cw': RefreshCw,
	'link-2': Link,
	'shield-check': ShieldCheck,
	privacy: ShieldCheck,

	// Sales & subscription metric icons
	banknote: Banknote,
	'calendar-sync': CalendarSync,
	gem: Gem,
	'mouse-pointer-click': MousePointerClick,
	receipt: Receipt,
	'trending-down': TrendingDown,
	'trending-up': TrendingUp,
	datatable: Table2
};


// Define types for icon names and colors
type IconName = keyof typeof iconComponents | string;
type ColorName = keyof typeof ICON_COLORS | string;

/** All registered icon names, for the Storybook icon gallery. */
export const ICON_NAMES = Object.keys( iconComponents );

// Props interface for the Icon component
interface IconProps {
	name?: IconName;
	color?: ColorName;
	size?: number;
	strokeWidth?: number;
	tooltip?: string;
	onClick?: () => void;
	className?: string;
	style?: React.CSSProperties;
}

const Icon = memo(
	({
		style = {},
		name = 'bullet',
		color,
		size = 18,
		strokeWidth = 1.5,
		tooltip,
		onClick,
		className
	}: IconProps ) => {

		// A colour class in className sets the colour when no color is given; see resolveIconColor().
		const colorVal = resolveIconColor( color, className );
		const fillVal = resolveFillColor( color );

		// Get the icon component or fallback to Circle
		const IconComponent =
			iconComponents[name as keyof typeof iconComponents] || Circle;

		// Create the icon component props
		const iconProps: LucideProps = {
			size,
			color: 'currentColor',
			strokeWidth,
			style
		};

		/**
		 * Render the icon with special handling for certain icons
		 *
		 * @return {JSX.Element} The rendered icon component
		 */
		// fallow-ignore-next-line complexity
		const renderIcon = () => {

			// Special handling for bullet and dot icons - they should be filled
			if (
				( 'bullet' === name || 'dot' === name ) &&
				IconComponent === Circle
			) {
				return (
					<Circle
						{...iconProps}
						className={fillVal && `fill-${fillVal}`}
					/>
				);
			}

			// Special handling for star-filled - should be filled
			if ( 'star-filled' === name && IconComponent === Star ) {
				return (
					<Star
						{...iconProps}
						className={fillVal && `fill-${fillVal}`}
					/>
				);
			}

			// Special handling for loading icon - should spin
			if ( 'loading' === name && IconComponent === LoaderCircle ) {
				return (
					<LoaderCircle
						{...iconProps}
						className={clsx(
							className,
							'animate-spin [animation-duration:1s]',
							colorVal && `text-${colorVal}`
						)}
					/>
				);
			}

			return (
				<IconComponent
					className={clsx( className, colorVal && `text-${colorVal}` )}
					{...iconProps}
				/>
			);
		};

		/**
		 * Handle click event
		 *
		 * @return void
		 */
		const handleClick = () => {
			if ( onClick ) {
				onClick();
			}
		};

		const iconElement = (
			<div
				onClick={() => handleClick()}
				className="flex items-center justify-center"
			>
				{renderIcon()}
			</div>
		);

		if ( tooltip ) {
			return <Tooltip content={tooltip}>{iconElement}</Tooltip>;
		}

		return iconElement;
	}
);

Icon.displayName = 'BurstIcon';

export default Icon;
