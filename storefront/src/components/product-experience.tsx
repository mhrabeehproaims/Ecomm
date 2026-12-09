'use client';

import { type ReactNode, useEffect, useState } from 'react';
import { emitGa4Ecommerce, trackFirstPartyEvent } from '@/lib/analytics';
import type { Product, ProductVariant } from '@/lib/contracts';
import { money, numberOrNull, plainText, productPrice } from '@/lib/catalog';
import { colourGallery } from '@/lib/variants';
import { mediaUrl } from '@/lib/media';
import { ProductGallery } from './product-gallery';
import { ProductActions } from './product-actions';
import { Modal } from './modal';
import { RatingBadge } from './review-stars';

export function ProductExperience({ product, imageOrigin, children, compact = false }: { product: Product; imageOrigin: string; children?: ReactNode; compact?: boolean }) {
  const [selection,setSelection] = useState<{variant:ProductVariant | null;colour:number | null | undefined}>({variant:null,colour:undefined});
  const [chart,setChart] = useState(false);
  const gallery = colourGallery(product,selection.colour);
  const paths = gallery.length ? gallery.map(image=>image.path) : [product.primary_image,...(product.images || [])].filter((v):v is string=>Boolean(v));
  const images = [...new Set(paths.map(path=>mediaUrl(imageOrigin,path,product.image_path)).filter((v):v is string=>Boolean(v)))];
  const price = selection.variant?.price ?? productPrice(product), mrp=selection.variant?.mrp ?? numberOrNull(product.mrp);
  useEffect(() => {
    trackFirstPartyEvent({ event_name: 'view_item', product_ref: product.product_id });
    emitGa4Ecommerce({ event: 'view_item', currency: 'INR', value: Number(price ?? 0), items: [{ item_id: product.public_id || product.style_code || product.product_name, item_name: product.product_name, item_category: product.category, item_brand: product.brand, price: Number(price ?? 0), quantity: 1 }] });
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [product.product_id]);
  const specs = Object.entries({Brand:product.brand,Category:product.category,...(product.specifications || {})}).filter(([,value])=>value);
  const stock = selection.variant?.stock ?? numberOrNull(product.stock);
  return <><ProductGallery key={String(selection.colour)} images={images} name={product.product_name} altTexts={gallery.map(image=>image.alt || product.product_name)}/><div className={compact ? 'quick-view-copy' : 'product-information'}>
    {compact && <><p className="eyebrow">{product.category}</p><h3>{product.product_name}</h3></>}
    <RatingBadge summary={product.rating_summary} />
    {plainText(product.description) && <p className="detail-description">{plainText(product.description)}</p>}
    <div className="detail-price" aria-live="polite">{price===null ? 'Price unavailable' : money(price)}{price!==null && mrp!==null && mrp>price && <del>MRP {money(mrp)}</del>}</div>
    {product.offer?.title && <p className="offer-note">{product.offer.title}</p>}
    <p className={`detail-stock ${stock && stock > 0 ? 'available' : ''}`} aria-live="polite">{stock === null ? 'Availability not provided' : stock > 0 ? `${stock} available` : 'Currently out of stock'}</p>
    <ProductActions product={product} productId={product.product_id} stock={numberOrNull(product.stock)} size={product.size} name={product.product_name} category={product.category} compact={compact} onSelection={setSelection}/>
    {product.size_chart && <><button type="button" className="text-link" onClick={()=>setChart(true)}>Size chart</button><Modal open={chart} onClose={()=>setChart(false)} title={product.size_chart.name}><p>Measurements in {product.size_chart.unit}</p><div className="size-chart-scroll"><table><thead><tr><th>Size</th>{product.size_chart.definitions.map(d=><th key={d}>{d}</th>)}</tr></thead><tbody>{product.size_chart.measurements.map(row=><tr key={row.size_id}><th>{row.size || row.size_id}</th>{product.size_chart!.definitions.map(d=><td key={d}>{row.values[d] ?? '—'}</td>)}</tr>)}</tbody></table></div><p>{plainText(product.size_chart.instructions)}</p></Modal></>}
    {specs.length>0 && <details className="detail-disclosure" open><summary>Fabric &amp; specifications</summary><dl className="specifications">{specs.map(([key,value])=><div key={key}><dt>{key.replace(/([A-Z])/g,' $1')}</dt><dd>{value}</dd></div>)}{product.material_composition && <div><dt>Composition</dt><dd>{product.material_composition}</dd></div>}{product.country_of_origin && <div><dt>Country of origin</dt><dd>{product.country_of_origin}</dd></div>}</dl></details>}
    {product.care_instructions && <details className="detail-disclosure"><summary>Wash &amp; care instructions</summary><p>{plainText(product.care_instructions)}</p></details>}
    {children}
  </div></>;
}
