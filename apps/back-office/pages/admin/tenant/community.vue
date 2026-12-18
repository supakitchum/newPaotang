<template>
  <div>
    <AdminPageHeader title="Community" :breadcrumbs="['Admin', 'Tenant', 'Community']">
      <template #actions>
        <button class="btn btn-light" :disabled="busy" @click="load">{{ t('Refresh') }}</button>
      </template>
    </AdminPageHeader>
    <div class="d-flex gap-2 flex-wrap mb-3">
      <button v-for="(title, key) in queues" :key="key" class="btn"
        :class="key === queue ? 'btn-primary' : 'btn-light'" :disabled="busy"
        @click="changeQueue(key)">{{ t(title) }}</button>
    </div>
    <AdminAlert v-if="error" type="danger" :message="error" />
    <div v-if="busy" class="spinner-border text-primary" role="status" />
    <p v-else-if="!rows.length" class="text-muted">{{ t('No items in this queue') }}</p>
    <article v-for="row in rows" :key="row.report_id || row.id || row.post_id + row.created_at" class="card custom-card">
      <div class="card-body">
        <template v-if="queue === 'history'">
          <strong>{{ t(actions[row.action]) }}</strong> · {{ row.admin_id }} · {{ row.created_at }}
          <p class="text-break">{{ row.post_id }} {{ row.report_id ? '#' + row.report_id : '' }} · {{ row.reason }}</p>
        </template>
        <template v-else>
          <div v-if="row.target" class="alert alert-warning text-break">
            <strong>{{ t(row.target === 'user' ? 'Member report' : 'Post report') }} #{{ row.report_id }}</strong>
            · {{ row.reported_at }}<br>{{ row.reason }}
          </div>
          <strong>#{{ row.author }}</strong> · {{ row.published_at }} · {{ row.id }}
          <span v-if="row.approved && !row.suspended" class="badge bg-success ms-2">Android / iOS</span>
          <p class="mt-2 text-break" style="white-space: pre-wrap">{{ row.body }}</p>
          <button v-if="row.images.length" class="btn btn-outline-primary btn-sm mb-2"
            :disabled="busy" @click="review(row)">{{ t('Review photos') }} ({{ row.images.length }})</button>
          <div class="d-flex flex-wrap gap-2">
            <img v-for="(src, i) in pictures[row.id]" :key="i" :src="src" class="img-fluid rounded" :alt="row.id + ' ' + (i + 1)">
          </div>
          <div class="form-text">{{ t('Review every photo and the text for sales, payment links, QR codes, abuse and personal data.') }}</div>
          <form class="row g-2 mt-1" @submit.prevent="decide(row)">
            <div class="col-md-4">
              <select v-model="row.choice" class="form-select" :aria-label="t('Action')" required>
                <option value="" disabled>{{ t('Action') }}</option>
                <option v-for="action in choices(row)" :key="action" :value="action">{{ t(actions[action]) }}</option>
              </select>
            </div>
            <div class="col-md">
              <input v-model.trim="row.note" class="form-control" maxlength="500" required
                :placeholder="t('Decision reason')" :aria-label="t('Decision reason')">
            </div>
            <div class="col-md-auto">
              <button class="btn btn-primary" :disabled="busy || !row.note || !choices(row).includes(row.choice)">{{ t('Save') }}</button>
            </div>
          </form>
        </template>
      </div>
    </article>
    <div class="d-flex gap-2 align-items-center">
      <button class="btn btn-light" :disabled="busy || page === 1" @click="page--">{{ t('Previous') }}</button>
      {{ page }}
      <button class="btn btn-light" :disabled="busy || !more" @click="page++">{{ t('Next') }}</button>
    </div>
  </div>
</template>

<script setup lang="ts">
definePageMeta({ layout: 'admin' })
const api = useAdminApi()
const session = useAdminSession()
const locale = useAdminLocale()
const t = (label: string) => locale.phrase(label)
const queues = { reports: 'Reported content', pending: 'Pending mobile app review', all: 'All member posts', history: 'Decision history' }
const actions: Record<string, string> = {
  approve: 'Approve for both apps', hide: 'Hide post and photos', restore: 'Restore post for review',
  suspend: 'Suspend community access', reinstate: 'Restore community access', dismiss: 'Dismiss report',
}
const queue = ref<keyof typeof queues>('reports')
const page = ref(1)
const tenant = computed(() => session.currentTenantId.value)
const busy = ref(false)
const more = ref(false)
const rows = ref<Record<string, any>[]>([])
const pictures = ref<Record<string, string[]>>({})
const error = ref('')
let generation = 0
const endpoint = '/admin/tenant/community'
function changeQueue(key: keyof typeof queues) {
  queue.value = key
  page.value = 1
}
function choices(row: Record<string, any>) {
  if (row.target) return ['dismiss', ...(!row.hidden ? ['hide'] : []), ...(!row.suspended ? ['suspend'] : [])]
  const result = [row.hidden ? 'restore' : 'hide', row.suspended ? 'reinstate' : 'suspend']
  if (!row.hidden && !row.suspended && !row.approved && (!row.images.length || pictures.value[row.id]?.length === row.images.length)) result.unshift('approve')
  return result
}
async function load() {
  const current = ++generation
  rows.value = []
  pictures.value = {}
  more.value = busy.value = false
  error.value = ''
  if (!tenant.value) return
  busy.value = true
  try {
    const response = await api.apiFetch(endpoint, { scope: 'tenant', tenantId: tenant.value, query: { queue: queue.value, page: page.value } })
    if (current !== generation) return
    rows.value = response.data.map((row: any) => ({ ...row, choice: '', note: '' }))
    more.value = response.more
    if (!rows.value.length && page.value > 1) page.value--
  } catch (e: any) {
    if (current === generation) error.value = e.message
  } finally {
    if (current === generation) busy.value = false
  }
}
async function review(row: Record<string, any>) {
  const current = generation
  const tenantId = tenant.value
  busy.value = true
  try {
    const photos = []
    for (let i = 0; i < row.images.length; i++) {
      const response = await api.apiFetch(endpoint + '/' + encodeURIComponent(row.id) + '/images/' + i, { scope: 'tenant', tenantId })
      if (current !== generation) return
      photos.push(response.image)
    }
    pictures.value[row.id] = photos
  } catch (e: any) {
    if (current === generation) error.value = e.message
  } finally {
    if (current === generation) busy.value = false
  }
}
async function decide(row: Record<string, any>) {
  if (!tenant.value || busy.value || !choices(row).includes(row.choice) || !row.note) return
  const current = generation
  busy.value = true
  try {
    await api.apiFetch(endpoint + '/' + encodeURIComponent(row.id), {
      scope: 'tenant', tenantId: tenant.value, method: 'POST', idempotencyKey: api.idempotencyKey(),
      body: { action: row.choice, reason: row.note, report_id: row.report_id },
    })
    if (current === generation) await load()
  } catch (e: any) {
    if (current === generation) error.value = e.message
  } finally {
    if (current === generation) busy.value = false
  }
}
watch([tenant, queue, page], load, { immediate: true })
</script>
