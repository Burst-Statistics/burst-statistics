import Rise from './Rise';
import type { YirProduct } from '../types';

interface TileProps {
	product: YirProduct;
	label: string;
	detail: string;
	step: number;
}

/**
 * A product with its image, or a star when it has none.
 */
const ProductTile = ({ product, label, detail, step }: TileProps ) => (
	<Rise step={step} className="overflow-hidden rounded-2xl bg-(--yir-line)">
		{product.image ?
			<img src={product.image} alt="" className="block aspect-square w-full object-cover" /> :
			<div className="grid aspect-square place-items-center text-6xl text-(--yir-accent)" aria-hidden="true">★</div>}
		<div className="p-4">
			<small className="block text-xs font-bold uppercase tracking-[.12em] text-(--yir-soft)">{label}</small>
			<b className="block truncate text-lg text-(--yir-fg)">{product.title}</b>
			<span className="text-sm text-(--yir-soft)">{detail}</span>
		</div>
	</Rise>
);

export default ProductTile;
