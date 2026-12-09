import type { Metadata } from 'next';
import Link from 'next/link';
import { notFound } from 'next/navigation';
import { ArrowUpRight, Info, PackageOpen } from 'lucide-react';
import { getDeliveryCharges, getProduct, getProducts } from '@/lib/api';
import { apiOrigin } from '@/lib/config';
import { activeRecommendations, catalogHref, money, numberOrNull, plainText, productPrice } from '@/lib/catalog';
import { mediaUrl } from '@/lib/media';
import { CatalogState, ProductGrid, SectionHeading } from '@/components/catalog';
import { ProductExperience } from '@/components/product-experience';
import { ProductActions } from '@/components/product-actions';
import { ProductDescription } from '@/components/product-description';
import { ProductReviews } from '@/components/product-reviews';
import { ProductSupport } from '@/components/product-support';

type Props = { params: Promise<{ slug: string }>; searchParams: Promise<{ id?: string | string[] }> };
async function load(searchParams: Props['searchParams']) {
  const { id } = await searchParams;
  if (typeof id !== 'string' || id.length < 20 || id.length > 4096) return null;
  const [detail, catalog] = await Promise.all([getProduct(id), getProducts('', '', true)]);
  if (!detail.ok || !catalog.ok) return { error: true as const };
  const product = detail.data[0];
  if (!product || !activeRecommendations([product], catalog.data.data).length) return null;
  return { error: false as const, product, catalog: catalog.data.data };
}
export async function generateMetadata({ searchParams }: Props): Promise<Metadata> {
  const result = await load(searchParams);
  if (!result || result.error) return { title: 'Product details', robots: { index: false, follow: true } };
  const product = result.product;
  const description = plainText(product.description).slice(0, 155) || `Explore ${product.product_name} at Vanthara.`;
  const image = mediaUrl(apiOrigin, product.primary_image, product.image_path);
  return { title: product.product_name, description, openGraph: { title: product.product_name, description, ...(image ? { images: [{ url: image, alt: product.product_name }] } : {}) }, robots: { index: false, follow: true } };
}
export default async function ProductPage({ searchParams }: Props) {
  const [result, deliveryInfo] = await Promise.all([load(searchParams), getDeliveryCharges()]);
  if (!result) notFound();
  if (result.error) return <div className="container section"><CatalogState error /></div>;
  const { product, catalog } = result;
  const price = productPrice(product), mrp = numberOrNull(product.mrp), stock = numberOrNull(product.stock);
  const images = [...new Set([product.primary_image, ...(product.images || [])].filter((p): p is string => !!p))];
  const galleryImages = images.map(path => mediaUrl(apiOrigin, path, product.image_path)).filter((url): url is string => !!url);
  const related = catalog.filter(p => p.category === product.category && p.product_name !== product.product_name).slice(0, 4);
  const specs = [['Brand', product.brand], ['Category', product.category], ['Subcategory', product.sub_category], ['Weight', product.weight], ['Unit', product.unit], ['Size', product.size], ['Packaging', product.package_type]].filter(([, value]) => value !== null && value !== undefined && value !== '');
  const image = galleryImages[0] || null;
  const ratingSummary = product.rating_summary;
  const publishedReviews = (product.reviews || []).filter(r => r.rating >= 1 && r.rating <= 5 && r.comment.trim() !== '');
  const structured = {
    '@context': 'https://schema.org',
    '@type': 'Product',
    name: product.product_name,
    description: plainText(product.description) || undefined,
    image: image ? [image] : undefined,
    brand: product.brand ? { '@type': 'Brand', name: product.brand } : undefined,
    ...(price !== null ? { offers: { '@type': 'Offer', priceCurrency: 'INR', price, availability: stock !== null ? stock > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock' : undefined } } : {}),
    ...(ratingSummary && ratingSummary.review_count > 0 && ratingSummary.average_rating !== null && publishedReviews.length > 0 ? {
      aggregateRating: {
        '@type': 'AggregateRating',
        ratingValue: Number(ratingSummary.average_rating.toFixed(1)),
        reviewCount: ratingSummary.review_count,
        bestRating: 5,
        worstRating: 1,
      },
      review: publishedReviews.slice(0, 6).map(r => ({
        '@type': 'Review',
        author: { '@type': 'Person', name: r.author_name },
        ...(r.published_at ? { datePublished: r.published_at } : {}),
        ...(r.title ? { name: r.title } : {}),
        reviewBody: r.comment,
        reviewRating: { '@type': 'Rating', ratingValue: r.rating, bestRating: 5, worstRating: 1 },
      })),
    } : {}),
  };
  return <div className="container product-page">
    <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(structured).replace(/</g, '\\u003c') }} />
    <nav className="breadcrumbs" aria-label="Breadcrumb"><Link href="/">Home</Link><span>/</span><Link href="/products">Collection</Link>{product.category && <><span>/</span><Link href={catalogHref({ category: product.category })}>{product.category}</Link></>}</nav>
    <div className="product-detail"><div className="product-heading"><p className="eyebrow">{product.brand || 'The Vanthara collection'}</p><h1>{product.product_name}</h1></div><ProductExperience product={product} imageOrigin={apiOrigin}>
    <ProductSupport product={product} catalog={catalog} imageOrigin={apiOrigin} />
    <details className="detail-disclosure"><summary>Delivery &amp; returns</summary>
      {deliveryInfo.ok && deliveryInfo.data.rates.length > 0 && (
        <dl className="specifications">
          {deliveryInfo.data.rates.map(rate => (
            <div key={`${rate.name}-${rate.min_distance_km}-${rate.max_distance_km}`}>
              <dt>{rate.name} ({rate.min_distance_km}–{rate.max_distance_km} km)</dt>
              <dd>{rate.charge_minor === 0 ? 'Free' : money(rate.charge_minor / 100)}</dd>
            </div>
          ))}
        </dl>
      )}
      <p>Delivery charges will be confirmed by our team after your order is placed and collected separately.</p>
      <p>Return requests follow the policy recorded at purchase.</p>
      <Link className="text-link" href="/returns">Return information <ArrowUpRight size={14}/></Link>
    </details>
    </ProductExperience>
    </div><ProductDescription product={product} imageOrigin={apiOrigin} /><ProductReviews productId={product.product_id} initialSummary={product.rating_summary} initialReviews={product.reviews} />{related.length > 0 && <section className="section"><SectionHeading eyebrow="Keep exploring" title="A few more discoveries." /><ProductGrid products={related} /></section>}
  </div>;
}
