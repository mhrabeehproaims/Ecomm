'use client';
import Link from 'next/link';
import { useEffect, useId, useRef, useState } from 'react';
import { ShoppingBag } from 'lucide-react';
import { customerApi, CustomerClientError } from '@/lib/customer-client';
import { WishlistToggle } from './shopping-state';
import { AuthAlert } from './auth-alert';
import type { Product, ProductVariant } from '@/lib/contracts';
import { selectedVariant, sizeAfterColour } from '@/lib/variants';
import { QuantityStepper } from './quantity-stepper';
import { emitGa4Ecommerce } from '@/lib/analytics';

function LegacyProductActions({ productId, stock, size, name = 'Product', category, compact = false }: { productId: string; stock: number | null; size?: string | null; name?: string; category?: string | null; compact?: boolean }) {
  const availableSize = size?.trim();
  const sizeButton = useRef<HTMLButtonElement>(null);
  const sizeId = useId();
  const [sizePrompt, setSizePrompt] = useState(false);
  const [selected, setSelected] = useState(false), [quantity, setQuantity] = useState(1), [busy, setBusy] = useState(false), [message, setMessage] = useState(''), [signIn, setSignIn] = useState(false);
  const available = stock !== null && stock > 0;
  const needsSize = Boolean(availableSize) && !selected;
  async function add() {
    if (!available || busy) return;
    if (needsSize) {
      setSizePrompt(true);
      sizeButton.current?.focus({ preventScroll: true });
      sizeButton.current?.scrollIntoView({ block: 'center', behavior: 'auto' });
      return;
    }
    setBusy(true); setMessage(''); setSignIn(false);
    try { const result = await customerApi<{ message: string }>('cart-add', { product_id: productId, quantity }); setMessage(result.message); }
    catch (error) { if (error instanceof CustomerClientError && [401, 403].includes(error.status)) { setSignIn(true); setMessage(''); } else setMessage(error instanceof Error ? error.message : 'Please try again.'); }
    finally { setBusy(false); }
  }
  return <div className={`purchase-actions ${compact ? 'purchase-actions--compact' : ''}`}>
    {availableSize && <fieldset id={sizeId} className="size-choice"><legend>Size <span>{selected ? availableSize : 'Select your size'}</span></legend><div className="size-options"><button ref={sizeButton} type="button" aria-pressed={selected} disabled={!available} onClick={() => { setSelected(true); setSizePrompt(false); }}>{availableSize}</button></div><p role={sizePrompt ? 'status' : undefined}>{sizePrompt ? 'Choose a size to continue.' : 'Available size for this product.'}</p></fieldset>}
    {available && <div className="purchase-quantity"><span className="quantity-label">Quantity</span><QuantityStepper value={quantity} max={Math.min(stock || 1, 99)} label="Product quantity" onChange={setQuantity} /></div>}
    <div className="purchase-buy-row"><button type="button" className="button button-primary" disabled={busy || !available} aria-busy={busy} aria-controls={needsSize ? sizeId : undefined} onClick={() => void add()}><ShoppingBag size={18} aria-hidden="true" />{busy ? 'Adding…' : !available ? 'Unavailable' : needsSize ? 'Select a size' : 'Add to bag'}</button><WishlistToggle product={{ product_id: productId, product_name: name, category }} /></div>
    {message && <div className="purchase-message" role="status"><p>{message}</p><Link href="/cart" className="text-link">View your bag</Link></div>}
    <AuthAlert open={signIn} onClose={() => setSignIn(false)} />
  </div>;
}


type Selection = { variant: ProductVariant | null; colour: number | null | undefined };
type Props = { productId: string; stock: number | null; size?: string | null; name?: string; category?: string | null; compact?: boolean; product?: Product; onSelection?: (selection: Selection) => void };
export function ProductActions(props: Props) {
  return props.product?.variant_inventory ? <VariantActions {...props} product={props.product} /> : <LegacyProductActions {...props} />;
}

function VariantActions({ product, compact = false, onSelection }: Props & { product: Product }) {
  const variants = product.variants || [];
  const colours = [...new Map(variants.map(v => [v.colour_id, v])).values()];
  const sizes = [...new Map(variants.map(v => [v.size_id, v])).values()];
  const [colour, setColour] = useState<number | null | undefined>(colours.every(v=>v.colour_id===null) ? null : undefined);
  const [size, setSize] = useState<number | null | undefined>(sizes.every(v=>v.size_id===null) ? null : undefined);
  const [quantity,setQuantity] = useState(1), [busy,setBusy] = useState(false), [message,setMessage] = useState(''), [prompt,setPrompt] = useState(false), [signIn,setSignIn] = useState(false);
  const busyRef = useRef(false), choices = useRef<HTMLDivElement>(null);
  const variant = selectedVariant(product,colour,size);
  const available = variants.some(v=>v.available);
  const max = Math.min(99,variant?.stock || 1);
  useEffect(()=>{ setQuantity(q=>Math.min(q,max)); onSelection?.({variant,colour}); },[variant,colour,max,onSelection]);
  async function add() {
    if (busyRef.current || !available) return;
    if (!variant || !variant.available) { setPrompt(true); choices.current?.querySelector<HTMLButtonElement>('button:not([disabled])[aria-pressed="false"]')?.focus(); return; }
    busyRef.current=true; setBusy(true); setMessage('');
    try { const result=await customerApi<{message:string}>('cart-add',{product_id:product.product_id,variant_id:variant.variant_id,quantity});setMessage(result.message); emitGa4Ecommerce({ event: 'add_to_cart', currency: 'INR', value: Number(variant.price ?? 0) * quantity, items: [{ item_id: variant.sku || product.public_id || product.product_name, item_name: product.product_name, item_category: product.category, item_brand: product.brand, item_variant: [variant.colour, variant.size].filter(Boolean).join(' / '), price: Number(variant.price ?? 0), quantity }] }); }
    catch(error){ if(error instanceof CustomerClientError && [401,403].includes(error.status))setSignIn(true);else setMessage(error instanceof Error ? error.message : 'Please try again.'); }
    finally { busyRef.current=false;setBusy(false); }
  }
  return <div className={'purchase-actions ' + (compact ? 'purchase-actions--compact' : '')}>
    <div ref={choices}>
    {colours.some(v=>v.colour_id!==null) && <fieldset className="size-choice colour-choice"><legend>Colour <span>{variants.find(v=>v.colour_id===colour)?.colour || 'Select your colour'}</span></legend><div className="size-options">{colours.map(v=><button key={v.colour_id ?? 'default'} type="button" aria-pressed={colour===v.colour_id} disabled={!variants.some(x=>x.colour_id===v.colour_id && x.available)} onClick={()=>{setColour(v.colour_id);setSize(sizeAfterColour(product,v.colour_id,size));setPrompt(false);}}><span className="colour-swatch" style={{backgroundColor:v.hex || undefined}} aria-hidden="true" />{v.colour || 'Default'}</button>)}</div></fieldset>}
    {sizes.some(v=>v.size_id!==null) && <fieldset className="size-choice"><legend>Size <span>{variants.find(v=>v.size_id===size)?.size || 'Select your size'}</span></legend><div className="size-options">{sizes.map(v=><button key={v.size_id ?? 'default'} type="button" aria-pressed={size===v.size_id} disabled={!variants.some(x=>x.size_id===v.size_id && (colour===undefined || x.colour_id===colour) && x.available)} onClick={()=>{setSize(v.size_id);setPrompt(false);}}>{v.size || 'Default'}</button>)}</div></fieldset>}
    </div>
    {prompt && <p role="status">Choose an available colour and size to continue.</p>}
    {variant && <p className="variant-identity">{variant.sku} · {variant.available ? String(variant.stock) + ' available' : 'Currently out of stock'}</p>}
    {variant?.available && <div className="purchase-quantity"><span className="quantity-label">Quantity</span><QuantityStepper value={quantity} max={max} label="Product quantity" onChange={setQuantity}/></div>}
    <div className="purchase-buy-row"><button type="button" className="button button-primary" disabled={busy || !available || Boolean(variant && !variant.available)} aria-busy={busy} onClick={()=>void add()}><ShoppingBag size={18}/>{busy ? 'Adding…' : !available ? 'Unavailable' : !variant ? (colour===undefined ? 'Select a colour' : 'Select a size') : 'Add to bag'}</button><WishlistToggle product={product}/></div>
    {message && <div className="purchase-message" role="status"><p>{message}</p><Link href="/cart" className="text-link">View your bag</Link></div>}
    <AuthAlert open={signIn} onClose={()=>setSignIn(false)}/>
  </div>;
}
