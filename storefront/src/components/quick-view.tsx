'use client';

import Link from 'next/link';
import { useEffect, useState } from 'react';
import { ArrowUpRight } from 'lucide-react';
import { productHref } from '@/lib/catalog';
import { productSchema, type Product } from '@/lib/contracts';
import { Modal } from './modal';
import { ProductExperience } from './product-experience';

export function QuickView({ productId, name, imageOrigin, label = 'Choose options' }: { productId: string; name: string; imageOrigin: string; label?: string }) {
  const [open, setOpen] = useState(false), [product, setProduct] = useState<Product | null>(null), [error, setError] = useState(''), [attempt, setAttempt] = useState(0);
  useEffect(() => {
    if (!open) return;
    const controller = new AbortController(); setError(''); setProduct(null);
    void (async () => {
      try {
        const response = await fetch(`/api/product?${new URLSearchParams({ id: productId })}`, { cache: 'no-store', signal: controller.signal });
        const body = await response.json();
        if (!response.ok) throw new Error(body.message || 'This piece could not be loaded.');
        setProduct(productSchema.parse(body.product));
      } catch (error) { if (!controller.signal.aborted) setError(error instanceof Error ? error.message : 'Please try again.'); }
    })();
    return () => controller.abort();
  }, [open, productId, attempt]);
  return <><button className="quick-view-trigger" type="button" aria-label={`Quick view ${name}`} onClick={() => { setOpen(true); }}>{label}</button><Modal open={open} onClose={() => setOpen(false)} title="A closer look" variant="center">
    {error ? <div className="quick-view-state" role="alert"><p>{error}</p><button type="button" className="text-link" onClick={() => setAttempt(attempt + 1)}>Try again</button></div> : !product ? <div className="quick-view-state" role="status"><span className="skeleton quick-view-skeleton" />Loading this piece…</div> : <div className="quick-view-content"><ProductExperience product={product} imageOrigin={imageOrigin} compact><Link className="text-link" href={productHref(product)} onClick={()=>setOpen(false)}>View full details <ArrowUpRight size={16}/></Link></ProductExperience></div>}
  </Modal></>;
}
