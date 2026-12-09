'use client';

import { useState } from 'react';
import { getAnalyticsConsent, isGa4Configured, setAnalyticsConsent, withdrawAnalyticsConsent, type AnalyticsConsentChoice } from '@/lib/analytics';
import { Modal } from './modal';

export function AnalyticsPreferencesButton() {
  const [open, setOpen] = useState(false);
  const [choice, setChoice] = useState<AnalyticsConsentChoice>(() => getAnalyticsConsent());
  const configured = isGa4Configured();

  const refreshAndOpen = () => {
    setChoice(getAnalyticsConsent());
    setOpen(true);
  };

  return (
    <>
      <button type="button" className="text-link" onClick={refreshAndOpen} data-analytics-preferences-trigger>
        Analytics preferences
      </button>
      <Modal open={open} onClose={() => setOpen(false)} title="Analytics & Privacy Preferences">
        <p>
          First-party storefront session metrics avoid personal contact fields, full IP addresses, and cross-site fingerprinting.
          Optional Google Analytics 4 remains disabled unless explicitly configured and consented.
        </p>
        <p className="form-help" data-analytics-consent-status>
          Current preference: <strong>{choice === 'granted' ? 'Optional analytics enabled' : choice === 'denied' ? 'Withdrawn / essential only' : 'Not granted (disabled by default)'}</strong>
          {!configured ? ' · GA4 measurement ID is not configured in this environment.' : ''}
        </p>
        <div className="d-flex flex-wrap gap-2 mt-3" style={{ display: 'flex', gap: '0.75rem', flexWrap: 'wrap', marginTop: '1rem' }}>
          <button
            type="button"
            className="button button-primary"
            onClick={() => {
              setAnalyticsConsent('granted');
              setChoice('granted');
            }}>
            Allow optional analytics
          </button>
          <button
            type="button"
            className="button button-outline"
            onClick={() => {
              withdrawAnalyticsConsent();
              setChoice('denied');
            }}>
            Withdraw consent
          </button>
        </div>
      </Modal>
    </>
  );
}
