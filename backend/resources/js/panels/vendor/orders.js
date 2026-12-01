/**
 * Vendor orders / returns / refunds / payment gateways pages (VEN-020…023, VEN-078):
 * print, carrier estimate and selection helpers shared with the admin (orders-shared.js),
 * plus the Orders queue head (live matched count, filtered report, KPI drag row).
 */
import { initOrderPage } from '../orders-shared.js';
import { initQueue } from './queue.js';

export default function init(root) {
    initOrderPage(root);
    initQueue(root ?? document);
}
