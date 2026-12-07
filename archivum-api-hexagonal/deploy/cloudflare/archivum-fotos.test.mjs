import assert from 'node:assert/strict'
import { test } from 'node:test'
import worker from './archivum-fotos.mjs'

const photoKey = 'perfumes/tienda/foto.JPG'
const original = `/${photoKey}`

function setup(t, vars = {}) {
  const entries = new Map()
  const previousCaches = globalThis.caches
  globalThis.caches = {
    default: {
      async match(request) {
        return entries.get(request.url)?.clone()
      },
      async put(request, response) {
        entries.set(request.url, response)
      },
    },
  }
  t.after(() => { globalThis.caches = previousCaches })

  const transform = t.mock.fn(() => ({ output }))
  const output = t.mock.fn(async () => ({ response: () => new Response('webp') }))
  const env = {
    ...vars,
    CATALOG_PHOTOS: {
      get: t.mock.fn(async (key) => key === photoKey ? {
        body: 'jpeg',
        size: 4,
        httpEtag: '"photo-etag"',
      } : null),
    },
    IMAGES: { input: t.mock.fn(() => ({ transform })) },
  }

  async function request(path, method = 'GET') {
    const pending = []
    const context = { waitUntil: (promise) => pending.push(promise) }
    const response = await worker.fetch(new Request(`https://photos.test${path}`, { method }), env, context)
    await Promise.all(pending)
    return response
  }

  return { request, env, transform, output }
}

test('returns 405 with the allowed methods for POST', async (t) => {
  const { request } = setup(t)
  const response = await request(original, 'POST')

  assert.equal(response.status, 405)
  assert.equal(response.headers.get('Allow'), 'GET, HEAD')
})

test('returns 404 for keys outside perfumes/ or with an unsupported extension', async (t) => {
  const { request, env } = setup(t)

  assert.equal((await request('/other/tienda/foto.JPG')).status, 404)
  assert.equal((await request('/perfumes/tienda/foto.gif')).status, 404)
  assert.equal(env.CATALOG_PHOTOS.get.mock.callCount(), 0)
})

test('returns 404 for widths not listed in IMAGE_WIDTHS', async (t) => {
  const { request, env } = setup(t, { IMAGE_WIDTHS: '480,800' })

  assert.equal((await request(`/imagenes/320${original}`)).status, 404)
  assert.equal(env.CATALOG_PHOTOS.get.mock.callCount(), 0)
})

test('returns 404 for variants when IMAGE_WIDTHS is absent', async (t) => {
  const { request, env } = setup(t)

  assert.equal((await request(`/imagenes/320${original}`)).status, 404)
  assert.equal(env.CATALOG_PHOTOS.get.mock.callCount(), 0)
})

test('serves the original with its headers for an uppercase extension', async (t) => {
  const { request } = setup(t)
  const response = await request(original)

  assert.equal(response.status, 200)
  assert.equal(response.headers.get('Content-Type'), 'image/jpeg')
  assert.equal(response.headers.get('Content-Length'), '4')
  assert.equal(response.headers.get('ETag'), '"photo-etag"')
  assert.equal(response.headers.get('Cache-Control'), 'public, max-age=3600, s-maxage=3600')
  assert.equal(response.headers.get('X-Content-Type-Options'), 'nosniff')
  assert.equal(await response.text(), 'jpeg')
})

test('serves a configured width as WebP and caches the result', async (t) => {
  const { request, env, transform, output } = setup(t, { IMAGE_WIDTHS: '480,800' })
  const variant = `/imagenes/800${original}`
  const response = await request(variant)
  const cached = await request(variant)

  assert.equal(response.status, 200)
  assert.equal(response.headers.get('Content-Type'), 'image/webp')
  assert.equal(await response.text(), 'webp')
  assert.equal(await cached.text(), 'webp')
  assert.equal(env.CATALOG_PHOTOS.get.mock.callCount(), 1)
  assert.deepEqual(env.IMAGES.input.mock.calls[0].arguments, ['jpeg'])
  assert.deepEqual(transform.mock.calls[0].arguments, [{ width: 800, fit: 'scale-down' }])
  assert.deepEqual(output.mock.calls[0].arguments, [{ format: 'image/webp', quality: 80 }])
})

test('redirects to the original with 302 if the transformation throws', async (t) => {
  const { request, output } = setup(t, { IMAGE_WIDTHS: '320,640,960' })
  output.mock.mockImplementation(async () => { throw new Error('Transformation failed') })

  const response = await request(`/imagenes/640${original}`)

  assert.equal(response.status, 302)
  assert.equal(response.headers.get('Location'), original)
})
