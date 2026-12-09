import Image from 'next/image';
import Link from 'next/link';
import { ArrowUpRight, MapPin, ShieldCheck, Sparkles, Truck } from 'lucide-react';
import { getBanners, getBrands, getCategories, getFeatured, getProducts, getTopSellers } from '@/lib/api';
import { apiOrigin } from '@/lib/config';
import { activeBanners, activeRecommendations, hasOffer, safeBannerLink } from '@/lib/catalog';
import { mediaUrl } from '@/lib/media';
import { CatalogState, CategoryGrid, ProductGrid, SectionHeading } from '@/components/catalog';
import { Media } from '@/components/media';
import { FashionHeroCarousel, type HeroSlide } from '@/components/fashion-hero-carousel';

export const metadata = { title: 'Vanthara — A considered point of view.', alternates: { canonical: '/' } };
export default async function HomePage() {
  const [categories, products, featured, top, banners, brands] = await Promise.all([getCategories(), getProducts(), getFeatured(), getTopSellers(), getBanners(), getBrands()]);
  const active = products.ok ? products.data.data : [];
  const featuredProducts = featured.ok && products.ok ? activeRecommendations(featured.data.data, active).slice(0, 4) : [];
  const topProducts = top.ok && products.ok ? activeRecommendations(top.data.data.flatMap(item => item.product ? [{ product_name: item.product.product_name, category: item.product.catalog_category }] : []), active).slice(0, 8) : [];
  const offers = active.filter(hasOffer).slice(0, 4);
  const promotions = banners.ok ? activeBanners(banners.data) : [];
  const campaign = promotions.find(banner => mediaUrl(apiOrigin, banner.banner_image, null, 'BannerImage'));
  const campaignImage = campaign ? mediaUrl(apiOrigin, campaign.banner_image, null, 'BannerImage') : null;
  const heroSlides: HeroSlide[] = promotions.length > 0
    ? promotions.slice(0, 3).flatMap(banner => {
      const image = mediaUrl(apiOrigin, banner.banner_image, null, 'BannerImage');
      return image ? [{ id: String(banner.banner_id), image, title: banner.banner_title, subtitle: banner.banner_subtitle, buttonText: banner.button_text, buttonLink: banner.button_link, buttonColor: banner.button_color, buttonTextColor: banner.button_text_color, buttonFontSize: banner.button_font_size, buttonShape: banner.button_shape, buttonPositionType: banner.button_position_type, presetPosition: banner.preset_position, buttonX: banner.button_x_position, buttonY: banner.button_y_position, remote: true }] : [];
    })
    : [{ id: 'hero-editorial', image: '/fashion/hero-campaign.webp' }, { id: 'hero-detail', image: '/fashion/editorial-campaign.webp' }];
  return <div className="fashion-home">
    <FashionHeroCarousel slides={heroSlides} />
    <section className="fashion-service-strip" aria-label="Vanthara shopping highlights">
      <div className="container fashion-service-grid">
        <div><Sparkles size={18} aria-hidden="true" /><span><strong>Considered Fabrics</strong>Natural weaves &amp; tailored silhouettes</span></div>
        <div><MapPin size={18} aria-hidden="true" /><span><strong>Distance-Based Delivery</strong>Transparent fee by dispatch distance</span></div>
        <div><ShieldCheck size={18} aria-hidden="true" /><span><strong>Verified Reviews</strong>Feedback from delivered orders</span></div>
        <div><Truck size={18} aria-hidden="true" /><span><strong>Order Support</strong><Link href="/returns">Returns, exchanges &amp; assistance</Link></span></div>
      </div>
    </section>
    <section className="container section fashion-collections" id="categories"><SectionHeading eyebrow="Shop by category" title="Explore collections." href="/categories" link="All collections" />{categories.ok && categories.data.data.length ? <CategoryGrid categories={categories.data.data.slice(0, 4)} /> : <CatalogState compact error={!categories.ok} title="More to discover, soon." description="Explore all available pieces in the collection." />}</section>
    <section className="container section fashion-arrivals" id="new-arrivals"><SectionHeading eyebrow="Fresh arrivals" title="New in the wardrobe." href="/products?sort=newest" link="View all pieces" />{!products.ok ? <CatalogState error /> : active.length ? <ProductGrid products={active.slice(0, 4)} eagerFirst /> : <CatalogState title="The next chapter is coming." description="Our latest pieces will appear here as they join the collection." />}</section>
    <section className="editorial-split"><div className="editorial-split-image"><Image src="/fashion/editorial-campaign.webp" alt="A Vanthara fashion editorial in deep green and warm ivory" fill sizes="(max-width: 767px) 100vw, 50vw" /></div><div className="editorial-split-copy"><p className="eyebrow">A different kind of everyday</p><h2>Make room<br />for <em>yourself.</em></h2><p>A new perspective. An unexpected pairing. Find tailored pieces designed for comfort, clarity and longevity.</p><Link className="button button-primary" href="/products">Explore the edit <ArrowUpRight size={16} /></Link></div></section>
    {topProducts.length > 0 && <section className="container section fashion-popular"><SectionHeading eyebrow="Most-loved pieces" title="In good company." href="/products" link="Explore all pieces" /><ProductGrid products={topProducts} rail /></section>}
    {featuredProducts.length > 0 && <section className="container section featured-section"><SectionHeading eyebrow="Selected from the collection" title="The Vanthara edit." href="/products" /><ProductGrid products={featuredProducts} /></section>}
    {offers.length > 0 && <section className="container section"><SectionHeading eyebrow="Seasonal value" title="A little more to love." href="/products?collection=offers" link="View offers" /><ProductGrid products={offers} /></section>}
    {promotions.filter(banner => banner !== campaign).slice(0, 2).map(banner => <section key={String(banner.banner_id)} className="container section fashion-admin-banner"><Media src={mediaUrl(apiOrigin, banner.banner_image, null, 'BannerImage')} alt={banner.banner_title || 'Vanthara collection'} sizes="90vw" /><div><h2>{banner.banner_title}</h2><p>{banner.banner_subtitle}</p><Link className="text-link" href={safeBannerLink(banner.button_link)}>{banner.button_text || 'Explore the collection'}<ArrowUpRight size={16} /></Link></div></section>)}
    <section className="container fashion-brand-story"><p className="eyebrow">The label</p><h2>A considered <em>point of view.</em></h2><p>Getting dressed is personal. Get to know Vanthara, our fabrics, and our studio craft in Kerala.</p><Link className="button button-outline" href="/about">About Vanthara <ArrowUpRight size={16} /></Link></section>
    {brands.ok && brands.data.data.length > 0 && <section className="container fashion-labels"><p className="eyebrow">In the collection</p><div>{brands.data.data.map(brand => <Link key={String(brand.brand_id)} href={`/products?${new URLSearchParams({ brand: brand.brand_name })}`}>{brand.brand_name}</Link>)}</div></section>}
  </div>;
}
