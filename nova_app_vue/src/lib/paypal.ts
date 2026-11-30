import type { PayPalConfig } from '@/types/store'

export type CheckoutState = 'idle' | 'pending' | 'success' | 'error'
export type PayPalButtons = {
  render: (container: HTMLElement) => Promise<void>
  close?: () => Promise<void>
}
export type PayPalNamespace = {
  Buttons: (options: {
    style?: Record<string, string>
    createOrder: () => Promise<string>
    onApprove: () => Promise<void>
    onCancel?: () => void
    onError?: (error: unknown) => void
  }) => PayPalButtons
}

declare global {
  interface Window {
    paypal?: PayPalNamespace
  }
}

const sdkPromises = new Map<string, Promise<PayPalNamespace>>()

/** Loads the PayPal JS SDK once per client ID and currency. */
export function loadPayPal(config: PayPalConfig): Promise<PayPalNamespace> {
  const src = `https://www.paypal.com/sdk/js?${new URLSearchParams({
    'client-id': config.client_id ?? '',
    currency: config.currency,
    intent: 'capture',
    components: 'buttons',
  })}`
  const cached = sdkPromises.get(src)
  if (cached) return cached
  const promise = new Promise<PayPalNamespace>((resolve, reject) => {
    document.querySelectorAll('script[data-appnova-paypal]').forEach((script) => script.remove())
    const script = document.createElement('script')
    script.src = src
    script.async = true
    script.dataset.appnovaPaypal = 'true'
    script.onload = () =>
      window.paypal ? resolve(window.paypal) : reject(new Error('PayPal no se pudo cargar.'))
    script.onerror = () => {
      sdkPromises.delete(src)
      reject(new Error('No se pudo cargar PayPal Sandbox.'))
    }
    document.head.appendChild(script)
  })
  sdkPromises.set(src, promise)
  return promise
}
