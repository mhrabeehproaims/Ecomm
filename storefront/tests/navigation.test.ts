import assert from 'node:assert/strict';
import { test } from 'node:test';
import { getAccountNavState, getHeaderNavState, getOrderStatusTone } from '../src/lib/navigation';

test('customer account tabs highlight exactly one matching route including nested orders', () => {
  assert.deepEqual(getAccountNavState('/account'), { account: true, wishlist: false, bag: false, orders: false });
  assert.deepEqual(getAccountNavState('/wishlist/'), { account: false, wishlist: true, bag: false, orders: false });
  assert.deepEqual(getAccountNavState('/cart'), { account: false, wishlist: false, bag: true, orders: false });
  assert.deepEqual(getAccountNavState('/orders'), { account: false, wishlist: false, bag: false, orders: true });
  assert.deepEqual(getAccountNavState('/orders/14'), { account: false, wishlist: false, bag: false, orders: true });
  assert.deepEqual(getAccountNavState('/checkout'), { account: false, wishlist: false, bag: false, orders: false });
});

test('global storefront navigation isolates New Arrivals, Clothing, Collections, and subcategories', () => {
  const top = ['Shirt', 'Kurta', 'Saree'];

  const arrivals = getHeaderNavState('/products', 'sort=newest', top);
  assert.equal(arrivals.newArrivals, true);
  assert.equal(arrivals.clothing, false);
  assert.equal(arrivals.collections, false);
  assert.equal(arrivals.isCollectionActive('Shirt'), false);

  const clothing = getHeaderNavState('/products', '', top);
  assert.equal(clothing.newArrivals, false);
  assert.equal(clothing.clothing, true);
  assert.equal(clothing.collections, false);

  const topCollection = getHeaderNavState('/products', 'category=Shirt', top);
  assert.equal(topCollection.newArrivals, false);
  assert.equal(topCollection.clothing, false);
  assert.equal(topCollection.collections, false);
  assert.equal(topCollection.isCollectionActive('Shirt'), true);
  assert.equal(topCollection.isCollectionAllActive('Shirt'), true);

  const subCollection = getHeaderNavState('/products', 'category=Shirt&subcategory=Linen', top);
  assert.equal(subCollection.isCollectionActive('Shirt'), true);
  assert.equal(subCollection.isCollectionAllActive('Shirt'), false);
  assert.equal(subCollection.isSubcategoryActive('Shirt', 'Linen'), true);
  assert.equal(subCollection.isSubcategoryActive('Shirt', 'Denim'), false);

  const overflowCollection = getHeaderNavState('/products', 'category=Accessories', top);
  assert.equal(overflowCollection.collections, true);
  assert.equal(overflowCollection.clothing, false);

  const categoriesIndex = getHeaderNavState('/categories', '', top);
  assert.equal(categoriesIndex.collections, true);

  const orderDetail = getHeaderNavState('/orders/7', '', top);
  assert.equal(orderDetail.orders, true);
  assert.equal(orderDetail.accountAction, true);
  assert.equal(orderDetail.account, false);
});

test('order status badge semantic tones distinguish ordered, shipped, delivered, rejected, cancelled, and returned', () => {
  assert.equal(getOrderStatusTone('ordered'), 'info');
  assert.equal(getOrderStatusTone('confirmed'), 'info');
  assert.equal(getOrderStatusTone('processing'), 'warning');
  assert.equal(getOrderStatusTone('shipped'), 'purple');
  assert.equal(getOrderStatusTone('despatched'), 'purple');
  assert.equal(getOrderStatusTone('ontransist'), 'purple');
  assert.equal(getOrderStatusTone('delivered'), 'success');
  assert.equal(getOrderStatusTone('rejected'), 'danger');
  assert.equal(getOrderStatusTone('cancelled'), 'neutral');
  assert.equal(getOrderStatusTone('returned'), 'warning');
});
