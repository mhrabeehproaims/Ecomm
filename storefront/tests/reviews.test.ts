import assert from 'node:assert/strict';
import test from 'node:test';
import { productSchema } from '../src/lib/contracts';
import { orderSchema } from '../src/lib/customer-contracts';

test('product and order review contracts validate genuine review fields and omit fabricated ratings', () => {
  const withoutReviews = productSchema.parse({
    product_id: 'enc-product-12345678901234567890',
    product_name: 'Handloom Linen Shirt',
    rating_summary: {
      average_rating: null,
      review_count: 0,
      distribution: { '5': 0, '4': 0, '3': 0, '2': 0, '1': 0 },
      fit_breakdown: { runs_small: 0, true_to_size: 0, runs_large: 0, total: 0 },
    },
    reviews: [],
  });

  assert.equal(withoutReviews.rating_summary?.review_count, 0);
  assert.equal(withoutReviews.rating_summary?.average_rating, null);

  const withReviews = productSchema.parse({
    product_id: 'enc-product-12345678901234567890',
    product_name: 'Handloom Linen Shirt',
    rating_summary: {
      average_rating: 4.5,
      review_count: 2,
      distribution: { '5': 1, '4': 1, '3': 0, '2': 0, '1': 0 },
      fit_breakdown: { runs_small: 0, true_to_size: 2, runs_large: 0, total: 2 },
    },
    reviews: [
      {
        review_id: 11,
        rating: 5,
        title: 'Airy summer weave',
        comment: 'Comfortable linen fabric and clean stitching.',
        fit_feedback: 'true_to_size',
        fit_label: 'True to size',
        verified_purchase: true,
        author_name: 'Asha M.',
        purchased_size: 'M',
        purchased_colour: 'Ivory',
        admin_reply: 'Thank you for choosing Vanthara!',
        admin_replied_at: '2026-12-08T10:00:00+05:30',
        published_at: '2026-12-08T09:00:00+05:30',
      },
    ],
  });

  assert.equal(withReviews.rating_summary?.average_rating, 4.5);
  assert.equal(withReviews.reviews?.[0]?.author_name, 'Asha M.');
  assert.equal(withReviews.reviews?.[0]?.fit_feedback, 'true_to_size');

  const order = orderSchema.parse({
    order_id: 42,
    total_amount: 1499,
    discount: 0,
    total_tax_amount: 160,
    status: 'delivered',
    payment_method: 'cod',
    payment_status: 'paid',
    paid_at: '2026-12-08 10:00:00',
    items: [
      {
        order_item_id: 77,
        product_id: 'enc-product-12345678901234567890',
        product_name: 'Handloom Linen Shirt',
        variant_id: 5,
        sku: 'VNT-LIN-IVR-M',
        size: 'M',
        colour: 'Ivory',
        quantity: 1,
        price: 1499,
        total: 1499,
        is_returned: false,
        return_status: '',
        review_eligibility: { eligible: true, reason: 'eligible', has_review: false },
        review: null,
      },
      {
        order_item_id: 78,
        product_id: 'enc-product-98765432109876543210',
        product_name: 'Cotton Trouser',
        variant_id: 6,
        sku: 'VNT-TRS-BLK-32',
        size: '32',
        colour: 'Black',
        quantity: 1,
        price: 1999,
        total: 1999,
        is_returned: false,
        return_status: '',
        review_eligibility: { eligible: false, reason: 'already_reviewed', has_review: true },
        review: {
          review_id: 91,
          order_item_id: 78,
          rating: 4,
          title: 'Crisp tailoring',
          comment: 'Fits well through the waist and drapes nicely.',
          fit_feedback: 'true_to_size',
          fit_label: 'True to size',
          verified_purchase: true,
          moderation_status: 'published',
          moderation_status_label: 'Published',
          purchased_size: '32',
          purchased_colour: 'Black',
          purchased_sku: 'VNT-TRS-BLK-32',
        },
      },
    ],
  });

  assert.equal(order.items[0].review_eligibility?.eligible, true);
  assert.equal(order.items[1].review?.moderation_status, 'published');
});
