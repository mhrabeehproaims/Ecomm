'use client';
import Link from 'next/link';
import { useCallback, useEffect, useRef, useState } from 'react';
import { useRouter } from 'next/navigation';
import { Banknote } from 'lucide-react';
import { customerApi, CustomerClientError } from '@/lib/customer-client';
import { money } from '@/lib/catalog';
import type { CartItem, CheckoutQuote, Customer, Order } from '@/lib/customer-contracts';

export function SecureCheckout({
  customer,
  items,
  enabled,
  mode = 'disabled',
  availableMethods = [],
}: {
  customer: Customer;
  items: CartItem[];
  enabled: boolean;
  mode?: 'disabled' | 'sandbox' | 'local_cod' | 'live';
  availableMethods?: ('cod' | 'online')[];
}) {
  const router = useRouter();
  const [address, setAddress] = useState(customer.delivery_address.find(a => a.is_default)?.address_id || customer.delivery_address[0]?.address_id || 0);
  const [coupon, setCoupon] = useState(() => typeof window === 'undefined' ? '' : new URLSearchParams(window.location.search).get('coupon') || '');
  const methods: ('cod' | 'online')[] = availableMethods.length
    ? availableMethods
    : mode === 'local_cod'
      ? ['cod']
      : ['online', 'cod'];
  const codOnly = enabled && methods.length === 1 && methods[0] === 'cod';
  const [method, setMethod] = useState<'online' | 'cod'>(() => (methods.includes('cod') && !methods.includes('online') ? 'cod' : methods[0] || 'online'));
  const [quote, setQuote] = useState<CheckoutQuote | null>(null), [isPreview, setIsPreview] = useState(false), [busy, setBusy] = useState(false), [quoting, setQuoting] = useState(false), [error, setError] = useState('');
  const key = useRef('');
  const quoteSequence = useRef(0);
  const changed = () => { setQuote(null); setIsPreview(false); key.current = ''; setError(''); };
  const minor = (amount: number) => money(amount / 100);

  useEffect(() => {
    if (codOnly && method !== 'cod') {
      setMethod('cod');
    } else if (enabled && !methods.includes(method) && methods[0]) {
      setMethod(methods[0]);
    }
  }, [codOnly, enabled, method, methods]);

  const fetchQuote = useCallback(async (addrId: number, couponCode: string, payMethod: 'online' | 'cod') => {
    if (!items.length || !addrId) return;
    const effectiveMethod = codOnly ? 'cod' : payMethod;
    const seq = ++quoteSequence.current;
    setQuoting(true);
    setError('');
    setQuote(null);
    key.current = '';
    try {
      if (enabled) {
        const result = await customerApi<{ quote: CheckoutQuote }>('quote', {
          address_id: addrId,
          coupon_code: couponCode,
          payment_method: effectiveMethod,
        });
        if (seq !== quoteSequence.current) return;
        key.current = crypto.randomUUID();
        setIsPreview(false);
        setQuote(result.quote);
      } else {
        const result = await customerApi<{ preview: CheckoutQuote }>('preview', {
          address_id: addrId,
          coupon_code: couponCode,
          payment_method: effectiveMethod,
        });
        if (seq !== quoteSequence.current) return;
        setIsPreview(true);
        setQuote(result.preview);
      }
    } catch (e) {
      if (seq !== quoteSequence.current) return;
      setQuote(null);
      setError(e instanceof Error ? e.message : 'An estimate could not be prepared.');
    } finally {
      if (seq === quoteSequence.current) setQuoting(false);
    }
  }, [codOnly, enabled, items.length]);

  useEffect(() => {
    void fetchQuote(address, coupon, method);
  }, [address, coupon, method, fetchQuote]);

  const effectiveMethod = codOnly ? 'cod' : method;

  return <div className="shopping-columns secure-checkout"><section className="customer-panel"><h2>Delivery &amp; payment</h2>
    {mode === 'sandbox' ? <p className="sandbox-notice">ISOLATED TEST CHECKOUT — sample data and test payments only. Production checkout is disabled.</p>
      : (mode === 'live' || mode === 'local_cod') ? null
        : <p className="phase-notice" role="status">Checkout is temporarily unavailable. Showing a non-transactional delivery and order estimate — your bag is saved.</p>}
    {!items.length ? <p>Your bag is empty. <Link className="text-link" href="/products">Explore the collection</Link></p> : !customer.delivery_address.length ? <Link className="text-link" href="/account">Add a delivery address</Link> : <form id="secure-checkout-form" className="customer-form" onSubmit={async e => {
      e.preventDefault(); if (!enabled || !quote?.quote_id || !key.current || busy || quoting) return;
      setBusy(true); setError('');
      try {
        const result = await customerApi<{ order: Order }>('checkout', { quote_id: quote.quote_id, idempotency_key: key.current });
        router.push(`/orders/${result.order.order_id}`);
      } catch (e) {
        setError(e instanceof Error ? e.message : 'Check order history before retrying.');
        if (e instanceof CustomerClientError && [409, 422].includes(e.status)) setQuote(null);
      } finally { setBusy(false); }
    }}>
      <fieldset disabled={busy}><legend className="sr-only">Choose delivery and payment</legend>
        <label>Delivery address<select aria-label="Delivery address" value={address} onChange={e => { setAddress(Number(e.target.value)); changed(); }}>{customer.delivery_address.map(a => <option key={a.address_id} value={a.address_id}>{a.address_line1}, {a.city} {a.postal_code}</option>)}</select></label>
        <p className="form-help"><Link href="/account" className="text-link">Manage delivery addresses</Link></p>
        {quoting && <p className="delivery-distance-note" role="status">Preparing order quote…</p>}
        {codOnly ? (
          <div className="cod-payment-card" role="region" aria-label="Payment method">
            <div className="cod-payment-head">
              <Banknote size={20} aria-hidden="true" />
              <strong>Cash on Delivery</strong>
              <span className="status-badge">Selected</span>
            </div>
            <p>Pay in cash when your order is delivered. Online Razorpay payments are currently unavailable.</p>
          </div>
        ) : (
          <label>Payment method<select aria-label="Payment method" value={effectiveMethod} disabled={!enabled} onChange={e => { setMethod(e.target.value as 'online' | 'cod'); changed(); }}>{methods.includes('online') && <option value="online">{mode === 'live' ? 'Razorpay' : 'Razorpay (test mode only)'}</option>}{methods.includes('cod') && <option value="cod">Cash on delivery</option>}</select></label>
        )}
        <label>Coupon code<input name="coupon_code" maxLength={100} value={coupon} onChange={e => { setCoupon(e.target.value); changed(); }} /></label>
        <button type="button" className="button button-outline" disabled={!items.length || quoting} onClick={() => void fetchQuote(address, coupon, effectiveMethod)}>{quoting ? 'Calculating…' : enabled ? 'Review final quote' : 'Preview delivery estimate'}</button>
      </fieldset>
    </form>}
    {error && <p className="form-error" role="alert">{error}</p>}
    <p className="form-help">{effectiveMethod === 'cod' && enabled
      ? <>Your order is confirmed upon placement and remains payable in cash upon delivery. <Link href="/orders" className="text-link">Check your orders</Link> before retrying an interrupted submission.</>
      : <>An online order reserves items for 15 minutes. A successful payment must be verified before the order is confirmed. <Link href="/orders" className="text-link">Check your orders</Link> before retrying an interrupted submission.</>}</p>
  </section><aside className="customer-panel order-summary"><h2>Review your order</h2>
      {quote ? <div className="verified-quote"><p className={isPreview ? 'phase-notice' : 'form-success'} role="status">{isPreview ? 'Non-transactional estimate only. Order placement is currently disabled.' : 'Your final quote is ready.'}</p>{quote.items.map((item, i) => <div className="quote-item" key={`${item.name}-${i}`}><strong>{item.name}</strong><p>{[item.size, item.colour, item.sku].filter(Boolean).join(' / ')}</p><p>{item.quantity} × {minor(item.unit_minor)} <span>{minor(item.total_minor)}</span></p>{item.discount_minor > 0 && <p>Item discount {minor(item.discount_minor)}</p>}</div>)}<dl>
        <div><dt>Products</dt><dd>{minor(quote.subtotal_minor)}</dd></div><div><dt>Coupon discount</dt><dd>−{minor(quote.discount_minor)}</dd></div>
        {!(quote.delivery_policy === 'manual_collection' && !quote.delivery) && (
          <div><dt>Delivery</dt><dd>{minor(quote.shipping_minor)}</dd></div>
        )}
        <div><dt>Included tax</dt><dd>{minor(quote.tax_minor)}</dd></div>
        <div className="quote-payable"><dt>{isPreview ? 'Estimated total' : effectiveMethod === 'cod' ? 'Total payable on delivery' : 'Total payable'}</dt><dd>{minor(quote.total_minor)}</dd></div></dl>
        {(quote.delivery_policy === 'manual_collection' && !quote.delivery) && (
          <p className="form-help" role="note">Our team will confirm the applicable charge separately.</p>
        )}
        <p className="form-help">{isPreview ? 'No inventory is reserved and no payment is initiated while checkout is disabled.' : ``}</p></div>
        : <><p>{quoting ? 'Preparing order quote for your selected address…' : 'Review a final quote for your chosen address before placing an order.'}</p>{items.map(item => <p key={item.id}>{item.quantity} × {item.name} · {[item.size, item.colour, item.sku].filter(Boolean).join(' / ')}</p>)}</>}
      <button form="secure-checkout-form" type="submit" className="button button-primary" disabled={!enabled || busy || quoting || !quote || !items.length}>{busy ? 'Submitting once…' : !enabled ? 'Checkout unavailable' : (mode === 'live' || mode === 'local_cod') ? 'Place order' : 'Place isolated test order'}</button>
    </aside></div>;
}
