'use client';
import { useEffect, useRef, useState } from 'react';
import { Check } from 'lucide-react';
import { customerApi } from '@/lib/customer-client';
import type { ExchangeVariantOption, Order, OrderTracking, ReturnEligibility } from '@/lib/customer-contracts';

const STATUS_LABELS: Record<string, string> = {
  ordered: 'Order Placed',
  confirmed: 'Order Confirmed',
  processing: 'Processing',
  shipped: 'Shipped',
  ontransist: 'In Transit',
  out_for_delivery: 'Out for Delivery',
  delivered: 'Delivered',
  cancelled: 'Cancelled',
  rejected: 'Rejected',
};

function formatTimelineStamp(raw: string): { date: string; time: string } {
  const parsed = new Date(raw);
  if (Number.isNaN(parsed.getTime())) {
    return { date: raw, time: '' };
  }
  return {
    date: new Intl.DateTimeFormat('en-IN', {
      month: 'short',
      day: 'numeric',
      year: 'numeric',
      timeZone: 'Asia/Kolkata',
    }).format(parsed),
    time: new Intl.DateTimeFormat('en-IN', {
      hour: 'numeric',
      minute: '2-digit',
      hour12: true,
      timeZone: 'Asia/Kolkata',
    }).format(parsed),
  };
}

function buildTimelineSteps(events: OrderTracking['events']) {
  return events.map((event, idx) => {
    const key = event.status.toLowerCase();
    const label = STATUS_LABELS[key] || event.status.replaceAll('_', ' ');
    const stamp = formatTimelineStamp(event.changed_at);
    const terminated = key === 'cancelled' || key === 'rejected';
    return {
      key: `${event.status}-${event.changed_at}-${idx}`,
      label,
      subtitle: stamp.date ? `Updated on ${stamp.date}` : event.changed_at,
      time: stamp.time,
      completed: true,
      current: idx === events.length - 1 && !terminated,
    };
  });
}

export function OrderSupport({ order, refreshed }: { order: Order; refreshed: () => Promise<void> }) {
  const [eligibility, setEligibility] = useState<ReturnEligibility | null>(null), [tracking, setTracking] = useState<OrderTracking | null>(null);
  const [error, setError] = useState(''), [message, setMessage] = useState(''), [busy, setBusy] = useState(false);
  useEffect(() => {
    let active = true; setError('');
    void customerApi<{ eligibility: ReturnEligibility; tracking: OrderTracking }>(`order-support?order_id=${order.order_id}`)
      .then(data => { if (active) { setEligibility(data.eligibility); setTracking(data.tracking); } }).catch(e => { if (active) setError(e instanceof Error ? e.message : 'Order support is unavailable.'); });
    return () => { active = false; };
  }, [order]);
  const saved = async () => { setMessage('Return request submitted for review. A refund or replacement is not yet approved.'); await refreshed(); };
  return <div className="order-support">{message && <p role="status" className="form-success">{message}</p>}{error && <p role="alert" className="form-error">{error}</p>}
    {order.invoice && <a className="button button-outline" href={`/api/customer/document?order_id=${order.order_id}`}>Download invoice</a>}
    {order.checkout_state === 'payment_review' && <p className="phase-notice">Payment and refund records need review. Fulfillment is paused while the shop checks them.</p>}
    {order.checkout_state === 'refund_required' && <p className="phase-notice">Payment arrived after this reservation was released. Your order will not be fulfilled automatically; refund review is required.</p>}
    {order.checkout_state === 'reserved' && <div className="reservation-panel"><p>Items are reserved until {order.reservation_expires_at || 'the recorded expiry'}. If payment is interrupted, retry this order before creating another.</p><button className="button button-outline" disabled={busy} onClick={async () => {
      setBusy(true); setError(''); try { await customerApi('order-cancel', { order_id: order.order_id }); setMessage('Reservation cancelled. Your bag is saved.'); await refreshed(); } catch (e) { setError(e instanceof Error ? e.message : 'Cancellation could not be confirmed.'); } finally { setBusy(false); }
    }}>Cancel unpaid reservation</button></div>}
    {order.address_snapshot && <section className="order-address"><h3>Delivery address</h3><p>{order.address_snapshot.address_line1}{order.address_snapshot.address_line2 ? `, ${order.address_snapshot.address_line2}` : ''}<br />{order.address_snapshot.city}, {order.address_snapshot.state} {order.address_snapshot.postal_code}</p></section>}
    {tracking && (() => {
      const steps = buildTimelineSteps(tracking.events);
      return (
        <section className="order-tracking">
          <h3>Order updates</h3>
          {tracking.tracking_number && <p className="order-tracking-ref">Tracking reference: <strong>{tracking.tracking_number}</strong></p>}
          <ol className="order-timeline">
            {steps.map(step => (
              <li
                key={step.key}
                className={`order-timeline-step ${step.completed ? 'is-completed' : 'is-pending'} ${step.current ? 'is-current' : ''}`}
              >
                <span className="order-timeline-marker" aria-hidden="true">
                  {step.completed ? <Check size={14} strokeWidth={2.75} /> : null}
                </span>
                <div className="order-timeline-card">
                  <div className="order-timeline-head">
                    <strong>{step.label}</strong>
                    {step.time && <span className="order-timeline-time">{step.time}</span>}
                  </div>
                  <span className="order-timeline-sub">{step.subtitle}</span>
                </div>
              </li>
            ))}
          </ol>
          {/* <p className="form-help">Carrier tracking updates are not connected. These are the recorded Vanthara order updates.</p> */}
        </section>
      );
    })()}
    {order.status === 'delivered' && <section className="return-request"><h3>Request a return</h3><p className="form-help">Eligibility depends on your recorded delivery date, payment, policy and remaining purchased quantity. Requests require review.</p>{!eligibility ? <p>Checking return eligibility…</p> : eligibility.items.some(i => i.eligible) ? <ReturnForm order={order} eligibility={eligibility} submitted={saved} /> : <p>No items are currently eligible for another return request.</p>}</section>}
  </div>;
}

function formatDiff(minor: number): string {
  const rupees = (Math.abs(minor) / 100).toFixed(2);
  return minor > 0 ? `+₹${rupees}` : `-₹${rupees}`;
}

function ReturnForm({ order, eligibility, submitted }: { order: Order; eligibility: ReturnEligibility; submitted: () => Promise<void> }) {
  const choices = eligibility.items.filter(i => i.eligible);
  const [selected, setSelected] = useState(choices[0].order_item_id);
  const [type, setType] = useState<'refund' | 'replacement'>(choices[0].allowed_types[0]);
  const [quantityValue, setQuantityValue] = useState(1);
  const initialOptions = choices[0].exchange_options;
  const initialVariant = initialOptions?.variants.find(v => v.variant_id === initialOptions.original_variant_id) ?? initialOptions?.variants[0];
  const [selectedColourId, setSelectedColourId] = useState<number | null>(initialVariant?.colour_id ?? null);
  const [replacementVariantId, setReplacementVariantId] = useState<number | null>(initialVariant?.variant_id ?? null);
  const [busy, setBusy] = useState(false), [error, setError] = useState('');
  const key = useRef('');

  const rule = choices.find(i => i.order_item_id === selected) || choices[0];
  const exchangeOptions = type === 'replacement' ? rule.exchange_options : null;
  const variants = exchangeOptions?.variants || [];
  const colours = variants.reduce<Array<{ colour_id: number | null; colour: string; hex: string | null }>>((acc, v) => {
    if (!acc.some(c => c.colour_id === v.colour_id)) {
      acc.push({ colour_id: v.colour_id ?? null, colour: v.colour || 'Standard', hex: v.hex || null });
    }
    return acc;
  }, []);

  const visibleSizes = colours.length ? variants.filter(v => (v.colour_id ?? null) === selectedColourId) : variants;
  const selectedVariant: ExchangeVariantOption | undefined = variants.find(v => v.variant_id === replacementVariantId)
    || visibleSizes.find(v => v.eligible && v.stock >= quantityValue)
    || variants.find(v => v.is_same_variant);

  const unsupportedNotes = visibleSizes.filter(v => !v.eligible && v.reason);
  const replacementInvalid = Boolean(
    exchangeOptions && (!selectedVariant || !selectedVariant.eligible || selectedVariant.stock < quantityValue),
  );

  function selectOrderItem(id: number) {
    const nextRule = choices.find(i => i.order_item_id === id) || choices[0];
    setSelected(id);
    setType(nextRule.allowed_types[0]);
    setQuantityValue(1);
    const nextOrig = nextRule.exchange_options?.variants.find(v => v.variant_id === nextRule.exchange_options?.original_variant_id) ?? nextRule.exchange_options?.variants[0];
    setSelectedColourId(nextOrig?.colour_id ?? null);
    setReplacementVariantId(nextOrig?.variant_id ?? null);
    key.current = '';
  }

  function selectColour(colourId: number | null) {
    setSelectedColourId(colourId);
    const matching = variants.filter(v => (v.colour_id ?? null) === colourId);
    const preferred = matching.find(v => v.eligible && v.stock >= quantityValue) || matching[0];
    if (preferred) {
      setReplacementVariantId(preferred.variant_id);
    }
    key.current = '';
  }

  return <form className="customer-form" onSubmit={async e => {
    e.preventDefault();
    setError('');
    if (replacementInvalid) {
      setError(selectedVariant?.reason || 'Choose an available equal-value replacement variant before submitting.');
      return;
    }
    setBusy(true);
    if (!key.current) key.current = crypto.randomUUID();
    const data = Object.fromEntries(new FormData(e.currentTarget));
    try {
      await customerApi('return', {
        ...data,
        order_id: order.order_id,
        order_item_id: selected,
        return_type: type,
        quantity: Number(data.quantity),
        ...(exchangeOptions && selectedVariant ? { replacement_variant_id: selectedVariant.variant_id } : {}),
        request_key: key.current,
      });
      await submitted();
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Request could not be confirmed.');
    } finally {
      setBusy(false);
    }
  }}>
    <fieldset disabled={busy}>
      <legend className="sr-only">Return details</legend>
      <label>Order item<select aria-label="Order item" value={selected} onChange={e => selectOrderItem(Number(e.target.value))}>{choices.map(i => <option value={i.order_item_id} key={i.order_item_id}>{order.items.filter(item => item.order_item_id === i.order_item_id).map(item => [item.product_name, item.size, item.colour, item.sku].filter(Boolean).join(' / '))}</option>)}</select></label>
      <label>Return quantity<input name="quantity" type="number" min={1} max={rule.remaining_quantity} value={quantityValue} required onChange={e => { setQuantityValue(Math.max(1, Number(e.target.value) || 1)); key.current = ''; }} /></label>
      <label>Return type<select aria-label="Return type" value={type} onChange={e => { setType(e.target.value as 'refund' | 'replacement'); key.current = ''; }}>{rule.allowed_types.map(t => <option key={t} value={t}>{t === 'refund' ? 'Refund request' : 'Replacement / exchange request'}</option>)}</select></label>

      {exchangeOptions && <div className="exchange-picker" aria-label="Replacement variant selection">
        <p className="eyebrow">Replacement size &amp; colour</p>
        {!exchangeOptions.variant_exchange_enabled && <p className="form-help">Different-size and different-colour exchanges are disabled pending policy approval. Same-variant replacement remains selectable.</p>}
        {colours.length > 0 && <div className="colour-choice">
          <span className="form-label-inline">Replacement colour:</span>
          <div className="exchange-options-row size-options">
            {colours.map(c => {
              const hasAnyEligible = variants.some(v => (v.colour_id ?? null) === c.colour_id && v.eligible && v.stock >= quantityValue);
              return <button key={String(c.colour_id ?? c.colour)} type="button" className={selectedColourId === c.colour_id ? 'selected' : ''} aria-pressed={selectedColourId === c.colour_id} data-colour={c.colour} onClick={() => selectColour(c.colour_id)}>
                {c.hex && <span className="colour-swatch" style={{ backgroundColor: c.hex }} aria-hidden="true" />}
                <span>{c.colour}{!hasAnyEligible ? ' (Unavailable)' : ''}</span>
              </button>;
            })}
          </div>
        </div>}

        <div className="colour-choice">
          <span className="form-label-inline">Replacement size:</span>
          <div className="exchange-options-row size-options">
            {visibleSizes.map(v => {
              const insufficient = v.stock < quantityValue;
              const disabled = !v.eligible || insufficient;
              const label = v.size || v.sku || `Variant #${v.variant_id}`;
              return <button key={v.variant_id} type="button" className={selectedVariant?.variant_id === v.variant_id ? 'selected' : ''} aria-pressed={selectedVariant?.variant_id === v.variant_id} disabled={disabled} title={v.reason || (insufficient ? 'Insufficient stock' : undefined)} data-variant-id={v.variant_id} onClick={() => { setReplacementVariantId(v.variant_id); key.current = ''; }}>
                <span>{label}{insufficient ? ' (Out of stock)' : !v.eligible && v.price_difference_minor !== 0 ? ` (${formatDiff(v.price_difference_minor)})` : !v.eligible ? ' (Unavailable)' : ''}</span>
              </button>;
            })}
          </div>
        </div>

        {unsupportedNotes.length > 0 && <div className="form-help exchange-price-warning">{Array.from(new Set(unsupportedNotes.map(v => `${v.size || v.sku || 'Variant'}: ${v.reason}`))).map(msg => <p key={msg}>{msg}</p>)}</div>}

        {selectedVariant && <div className="exchange-summary">
          <strong>Selected replacement:</strong> {[selectedVariant.colour, selectedVariant.size, selectedVariant.sku].filter(Boolean).join(' / ')}
          <span> · {selectedVariant.stock} in stock · {selectedVariant.eligible ? 'Equal-value ₹0.00 difference (no additional payment)' : (selectedVariant.reason || 'Unavailable')}</span>
        </div>}
      </div>}

      <p className="form-help">Policy deadline: {rule.deadlines[type] || 'Unavailable'}</p>
      <label>Reason<textarea name="return_reason" minLength={5} maxLength={1000} required onChange={() => { key.current = ''; }} /></label>
      <label>Product condition<select aria-label="Product condition" name="product_condition" onChange={() => { key.current = ''; }}><option value="unused">Unused</option><option value="damaged">Damaged</option><option value="opened">Opened</option><option value="other">Other</option></select></label>
      <button className="button button-outline" disabled={busy || replacementInvalid}>{busy ? 'Submitting…' : 'Submit return request'}</button>
    </fieldset>
    {error && <p role="alert" className="form-error">{error}</p>}
  </form>;
}
