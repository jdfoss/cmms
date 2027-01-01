<script setup>
import { router } from "@inertiajs/vue3";
const { p } = defineProps(["p", "notices", "page", "req"]);
defineEmits(["go"]);
</script>
<template>
  <div class="row alerts" aria-live="polite">
    <button v-if="notices.updates" @click="$emit('go', 'requests', 'Updates')">
      Fault updates · {{ notices.updates }}
    </button>
    <button
      v-if="
        page === 'requests' &&
        p.tables.requests.some((x) => x.unread && x.reporter === p.user.id)
      "
      @click="
        router.post('/ack/' + p.site, {
          ids: p.tables.requests
            .filter((x) => x.unread && x.reporter === p.user.id)
            .map((x) => x.id),
        })
      "
    >
      Mark displayed updates read
    </button>
    <template v-if="!req">
      <button
        class="danger"
        v-if="notices.review"
        @click="$emit('go', 'plans', 'Paused')"
      >
        Paused PPM needs review · {{ notices.review }}
      </button>
      <button v-if="notices.approvals" @click="$emit('go', 'certificates')">
        Pending permits · {{ notices.approvals }}
      </button>
      <button
        v-if="notices.closure"
        @click="$emit('go', 'orders', 'Completed')"
      >
        Waiting for sign-off · {{ notices.closure }}
      </button>
      <button
        v-if="notices.closers"
        class="danger"
        @click="$emit('go', 'orders', 'Completed')"
      >
        Only one person here can sign off work
      </button>
      <button v-if="notices.buy" @click="$emit('go', 'purchases', 'Requested')">
        Purchase approvals · {{ notices.buy }}
      </button>
      <button
        class="danger"
        v-if="notices.reassign"
        @click="$emit('go', 'orders', 'Reassign')"
      >
        Reassign disabled users’ jobs · {{ notices.reassign }}
      </button>
      <button
        v-if="notices.suspended"
        class="danger"
        @click="$emit('go', 'mine', 'On hold')"
      >
        Stop work · {{ notices.suspended }} suspended permits
      </button>
      <button
        v-if="notices.emergency"
        class="danger"
        @click="$emit('go', 'requests', 'Emergency')"
      >
        Emergency faults ·
        {{ notices.emergency }}
      </button>
      <button class="routine" @click="$emit('go', 'requests', 'Submitted')">
        New faults ·
        {{ notices.submitted }}
      </button>
      <button class="routine" @click="$emit('go', 'mine')">
        Assigned to me ·
        {{ notices.assigned }}
      </button>
      <button
        :class="{ routine: !notices.overdue }"
        @click="$emit('go', 'orders', 'Overdue')"
      >
        Overdue jobs ·
        {{ notices.overdue }}
      </button></template
    >
  </div>
</template>
