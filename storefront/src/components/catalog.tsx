import Link from 'next/link';
import { ArrowRight, ArrowUpRight, PackageOpen, RefreshCw } from 'lucide-react';
import type { Category, Product } from '@/lib/contracts';
import { apiOrigin } from '@/lib/config';
import { money, numberOrNull, productHref, productPrice } from '@/lib/catalog';
import { mediaUrl } from '@/lib/media';
import { Media } from './media';
import { WishlistToggle } from './shopping-state';
import { QuickView } from './quick-view';
import { ProductShare } from './product-share';
import { RatingBadge } from './review-stars';

export function SectionHeading({ eyebrow, title, href, link = 'Explore all' }: { eyebrow: string; title: string; href?: string; link?: string }) {
  return <div className="section-heading"><div><p className="eyebrow">{eyebrow}</p><h2>{title}</h2></div>{href && <Link className="text-link" href={href}>{link}<ArrowUpRight size={17} /></Link>}</div>;
}

export function ProductCard({ product, priority = false }: { product: Product; priority?: boolean }) {
  const price = productPrice(product);
  const stock = numberOrNull(product.stock);
  const mrp = numberOrNull(product.mrp);
  const discount = price !== null && mrp !== null && mrp > price ? Math.round((1 - price / mrp) * 100) : 0;
  const href = productHref(product);
  const primarySrc = mediaUrl(apiOrigin, product.primary_image, product.image_path);
  const secondaryCandidate = (product.images || []).find(img => img && img !== product.primary_image && img !== product.image_path);
  const secondarySrc = secondaryCandidate ? mediaUrl(apiOrigin, secondaryCandidate, null) : null;
  const colourDots = [...new Map(
    (product.variants || [])
      .filter(v => v.colour)
      .map(v => [v.colour as string, { colour: v.colour as string, hex: v.hex || '#d8c3a8' }])
  ).values()];

  const unavailable = stock !== null && stock <= 0;

  return <article className="product-card">
    <div className="product-image-area">
      <Link href={href} prefetch={false} className={`product-picture ${secondarySrc ? 'has-secondary' : ''}`} aria-label={`View ${product.product_name}`}>
        <Media src={primarySrc} alt={product.product_name} priority={priority} sizes="(max-width: 599px) 46vw, (max-width: 1023px) 30vw, (max-width: 1359px) 23vw, 330px" />
        {secondarySrc && (
          <span className="product-secondary-frame" aria-hidden="true">
            <Media src={secondarySrc} alt="" sizes="(max-width: 599px) 46vw, (max-width: 1023px) 30vw, (max-width: 1359px) 23vw, 330px" />
          </span>
        )}
      </Link>
      {(discount > 0 || unavailable) && (
        <div className="product-badges">
          {discount > 0 && <span className="product-badge product-badge--sale">-{discount}%</span>}
          {unavailable && <span className="product-badge product-badge--stock">Out of Stock</span>}
        </div>
      )}
      <div className="product-card-actions">
        <WishlistToggle product={product} />
        <ProductShare name={product.product_name} path={href} />
      </div>
    </div>
    <div className="product-copy">
      <p className="product-category">{product.category || product.brand || 'Vanthara collection'}</p>
      <h3><Link href={href} prefetch={false} title={product.product_name}>{product.product_name}</Link></h3>
      <RatingBadge summary={product.rating_summary} compact />
      {colourDots.length > 0 && (
        <div className="product-card-colours" aria-label={`${colourDots.length} ${colourDots.length === 1 ? 'colour' : 'colours'} available`}>
          {colourDots.slice(0, 4).map(dot => (
            <span
              key={dot.colour}
              className="product-colour-dot"
              title={dot.colour}
              style={{ backgroundColor: /^#[0-9a-f]{3,8}$/i.test(dot.hex) ? dot.hex : '#d8c3a8' }}
            />
          ))}
          {colourDots.length > 4 && <span className="product-colour-more">+{colourDots.length - 4}</span>}
        </div>
      )}
      <p className="product-size">{[product.size, product.brand].filter(Boolean).join(' · ') || 'Tailored studio piece'}</p>
      <div className="product-bottom">
        <div className="price">
          <span>{price !== null ? money(price) : 'Price unavailable'}</span>
          {price !== null && mrp !== null && mrp > price && <del>{money(mrp)}</del>}
        </div>
      </div>
      <p className={`stock-label ${stock !== null && stock > 0 ? 'available' : ''}`}>
        {stock === null ? 'Availability not provided' : stock > 0 ? 'In stock' : 'Currently unavailable'}
      </p>
      <div className="product-card-cta">
        {unavailable ? (
          <Link href={href} prefetch={false} className="product-card-cta-link">
            View product
          </Link>
        ) : (
          <QuickView
            productId={product.product_id}
            name={product.product_name}
            imageOrigin={apiOrigin}
            label={product.variant_inventory || product.size ? 'Select options' : 'Choose options'}
          />
        )}
      </div>
    </div>
  </article>;
}
export function ProductGrid({ products, eagerFirst = false, rail = false }: { products: Product[]; eagerFirst?: boolean; rail?: boolean }) { return <div className={`product-grid ${rail ? 'product-grid--rail' : ''}`} data-count={products.length} {...(rail ? { tabIndex: 0, role: 'region', 'aria-label': 'Popular pieces; scroll for more' } : {})}>{products.map((p, index) => <ProductCard key={p.product_id} product={p} priority={eagerFirst && index === 0} />)}</div>; }

export function CategoryGrid({ categories }: { categories: Category[] }) {
  return <div className={`category-grid ${categories.length === 1 ? 'single-category' : ''}`}>{categories.map(c => <Link href={`/categories/${encodeURIComponent(c.name)}`} className="category-card" key={c.name}><Media src={mediaUrl(apiOrigin, c.image, c.image_url) || (/clothing|apparel|fashion|shirt/i.test(c.name) ? '/fashion/editorial-campaign.webp' : null)} alt={`${c.name} collection`} sizes="(max-width: 767px) 90vw, 46vw" /><div><p className="eyebrow">Explore the collection</p><h3>{c.name}</h3><span className="category-action">Discover more <ArrowUpRight size={16} aria-hidden="true" /></span></div></Link>)}</div>;
}

export function CatalogState({ error = false, compact = false, title, description }: { error?: boolean; compact?: boolean; title?: string; description?: string }) {
  return <div className={`catalog-state ${compact ? 'compact' : ''}`} role={error ? 'alert' : 'status'}><div className="state-icon">{error ? <RefreshCw size={25} strokeWidth={1.25} /> : <PackageOpen size={29} strokeWidth={1.1} />}</div><div><h3>{title || (error ? 'The collection is taking a moment.' : 'Good things are on their way.')}</h3><p>{description || (error ? 'We couldn’t reach this part of the catalog. Please try again in a moment.' : 'There are no products in this collection yet. Come back soon for new discoveries.')}</p></div>{error ? <a href="" className="text-link">Try again <RefreshCw size={14} /></a> : <Link href="/products" className="text-link">Explore the catalog <ArrowRight size={16} /></Link>}</div>;
}
