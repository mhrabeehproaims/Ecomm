import 'server-only';
import { cookies } from 'next/headers';
import { z } from 'zod';
import { apiOrigin } from './config';
import { customerSchema, orderSchema } from './customer-contracts';
import { openSession, sessionCookie } from './session-crypto';
import { permitsIsolatedCheckout } from './sandbox-policy';

export class CustomerError extends Error { constructor(public status: number, message: string, public errors?: Record<string, string[]>) { super(message); } }
export function sessionSecret() { const value = process.env.STOREFRONT_SESSION_SECRET || ''; if (value.length < 32) throw new CustomerError(503, 'Customer sessions are not configured.'); return value; }
export async function tokenFromCookie() { return openSession((await cookies()).get(sessionCookie)?.value, sessionSecret()); }

export async function customerRequest(path: string, token: string | null, method = 'GET', payload?: unknown, extraHeaders: Record<string, string> = {}): Promise<Record<string, unknown>> {
  let response: Response;
  try {
    response = await fetch(`${apiOrigin}/api/${path}`, { method, headers: { Accept: 'application/json', ...(payload ? { 'Content-Type': 'application/json' } : {}), ...(token ? { Authorization: `Bearer ${token}` } : {}), ...extraHeaders }, body: payload ? JSON.stringify(payload) : undefined, cache: 'no-store', redirect: 'error', signal: AbortSignal.timeout(12_000) });
  } catch { throw new CustomerError(503, 'We couldn’t reach the shop. Please try again.'); }
  let body: Record<string, unknown>;
  try { body = await response.json(); } catch { throw new CustomerError(502, 'The shop returned an unexpected response.'); }
  if (!response.ok || body.status === 'error' || body.status === 'failed' || body.status === false) {
    const publicUnavailable = new Set(['Razorpay test credentials are not configured. No payment was initiated.', 'Payment provider verification is unavailable. Check order status before retrying.', 'The payment provider response could not be confirmed. Check order status; another payment order was not created.']);
    const safe = typeof body.message === 'string' && (response.status < 500 || publicUnavailable.has(body.message)) ? body.message : response.status === 401 ? 'Please sign in again.' : 'The shop could not complete this request.';
    const errors = z.record(z.string(), z.array(z.string())).safeParse(body.errors);
    throw new CustomerError(response.status >= 400 ? response.status : 422, safe, errors.success ? errors.data : undefined);
  }
  return body;
}
export async function currentCustomer(token: string) {
  const response = await customerRequest('show-customer', token);
  const parsed = customerSchema.safeParse(response.data);
  if (!parsed.success) throw new CustomerError(502, 'Customer information is temporarily unavailable.');
  if (parsed.data.status !== 1) throw new CustomerError(403, 'This account is inactive. Please contact support.');
  return parsed.data;
}
export async function customerOrders(token: string) {
  const response = await customerRequest('purchase/history', token);
  const parsed = z.array(orderSchema).safeParse(response.data);
  if (!parsed.success) throw new CustomerError(502, 'Order information is temporarily unavailable.');
  return parsed.data;
}

export type CheckoutMode = 'disabled' | 'sandbox' | 'local_cod' | 'live';
export type PaymentMethodOption = 'cod' | 'online';

export interface CheckoutAvailability {
  enabled: boolean;
  mode: CheckoutMode;
  paymentTestConfigured: boolean;
  paymentConfigured: boolean;
  codEnabled: boolean;
  razorpayEnabled: boolean;
  availablePaymentMethods: PaymentMethodOption[];
  defaultPaymentMethod: PaymentMethodOption | null;
}

function parsePaymentMethods(raw: unknown, codEnabled: boolean, razorpayEnabled: boolean): PaymentMethodOption[] {
  if (Array.isArray(raw)) {
    const valid = raw.filter((m): m is PaymentMethodOption => m === 'cod' || m === 'online');
    if (valid.length > 0) return valid;
  }
  const methods: PaymentMethodOption[] = [];
  if (codEnabled) methods.push('cod');
  if (razorpayEnabled) methods.push('online');
  return methods;
}

export async function checkoutAvailability(): Promise<CheckoutAvailability> {
  const unavailable: CheckoutAvailability = {
    enabled: false,
    mode: 'disabled',
    paymentTestConfigured: false,
    paymentConfigured: false,
    codEnabled: false,
    razorpayEnabled: false,
    availablePaymentMethods: [],
    defaultPaymentMethod: null,
  };
  try {
    const capabilities = await customerRequest('checkout/capabilities', null);
    const mode = capabilities.checkoutMode;
    if (capabilities.checkoutEnabled !== true) return unavailable;

    const codEnabled = capabilities.codEnabled === true;
    const razorpayEnabled = typeof capabilities.razorpayEnabled === 'boolean' ? capabilities.razorpayEnabled : true;
    const availablePaymentMethods = parsePaymentMethods(capabilities.availablePaymentMethods, codEnabled, razorpayEnabled);
    const defaultPaymentMethod = availablePaymentMethods[0] ?? null;

    if (mode === 'live') {
      return {
        enabled: true,
        mode: 'live',
        paymentTestConfigured: capabilities.paymentTestConfigured === true,
        paymentConfigured: capabilities.paymentConfigured === true,
        codEnabled,
        razorpayEnabled,
        availablePaymentMethods,
        defaultPaymentMethod,
      };
    }

    if (mode === 'local_cod') {
      if (!codEnabled) return unavailable;
      return {
        enabled: true,
        mode: 'local_cod',
        paymentTestConfigured: false,
        paymentConfigured: false,
        codEnabled: true,
        razorpayEnabled: false,
        availablePaymentMethods: ['cod'],
        defaultPaymentMethod: 'cod',
      };
    }

    if (mode === 'sandbox' || capabilities.testMode === true) {
      if (process.env.STOREFRONT_SANDBOX_TRANSACTIONS !== 'true' || !['127.0.0.1', 'localhost'].includes(new URL(apiOrigin).hostname)) {
        return unavailable;
      }
      const response = await fetch(`${apiOrigin}/__storefront-test/identity`, { cache: 'no-store', signal: AbortSignal.timeout(5000) });
      const body = await response.json();
      if (!permitsIsolatedCheckout(apiOrigin, true, body)) return unavailable;
      return {
        enabled: true,
        mode: 'sandbox',
        paymentTestConfigured: capabilities.paymentTestConfigured === true,
        paymentConfigured: capabilities.paymentConfigured === true,
        codEnabled,
        razorpayEnabled,
        availablePaymentMethods,
        defaultPaymentMethod,
      };
    }

    return unavailable;
  } catch {
    return unavailable;
  }
}

export async function isolatedTransactionsEnabled() {
  const availability = await checkoutAvailability();
  return availability.enabled && availability.mode === 'sandbox';
}
