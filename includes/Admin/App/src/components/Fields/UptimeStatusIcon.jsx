/**
 * Shapes and colour per check status. A status without an entry, such as "checking", gets the clock.
 */
const ICONS = {
	good: {
		tone: 'text-primary',
		shapes: [ <circle key="c" cx="12" cy="12" r="10" />, <path key="p" d="m8 12 3 3 5-6" /> ]
	},
	warn: {
		tone: 'text-orange',
		shapes: [ <circle key="c" cx="12" cy="12" r="10" />, <path key="p" d="M12 8v4M12 16h.01" /> ]
	},
	bad: {
		tone: 'text-red',
		shapes: [ <circle key="c" cx="12" cy="12" r="10" />, <path key="p" d="M12 8v4M12 16h.01" /> ]
	},
	down: {
		tone: 'text-red',
		shapes: [ <circle key="c" cx="12" cy="12" r="10" />, <path key="p" d="m9 9 6 6M15 9l-6 6" /> ]
	},
	blocked: {
		tone: 'text-orange',
		shapes: [ <path key="t" d="M12 3 2 21h20L12 3Z" />, <path key="p" d="M12 10v5M12 18h.01" /> ]
	},
	checking: {
		tone: 'text-text-gray',
		shapes: [ <circle key="c" cx="12" cy="12" r="10" />, <path key="p" d="M12 7v5l3 2" /> ]
	}
};

/**
 * Icon for an uptime check status.
 *
 * @param {Object} props        Component props.
 * @param {string} props.status Check status: good, warn, bad, down, blocked or checking.
 * @return {JSX.Element} The icon.
 */
const UptimeStatusIcon = ({ status }) => {
	const icon = ICONS[ status ] || ICONS.checking;
	return (
		<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className={`shrink-0 ${icon.tone}`} aria-hidden="true">
			{icon.shapes}
		</svg>
	);
};

export default UptimeStatusIcon;
