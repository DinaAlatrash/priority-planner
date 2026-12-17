<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
    weeklyHours: { type: Array, default: () => [6, 6, 6, 6, 6, 6, 6] },
    updateUrl: String,
    csrfToken: String,
});

const dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

const hours = ref(props.weeklyHours.map((value) => Number(value)));
const saving = ref(false);
const message = ref('');
const errorMessage = ref('');

function isValid(value) {
    return value !== '' && value !== null && Number.isFinite(Number(value)) && Number(value) >= 0 && Number(value) <= 24;
}

const allValid = computed(() => hours.value.every(isValid));

const total = computed(() =>
    hours.value.reduce((sum, value) => sum + (isValid(value) ? Number(value) : 0), 0)
);

function formatHours(value) {
    const whole = Math.floor(value);
    const minutes = Math.round((value - whole) * 60);
    return minutes ? `${whole}h ${minutes}m` : `${whole}h`;
}

function barWidth(value) {
    return isValid(value) ? Math.min(100, (Number(value) / 12) * 100) : 0;
}

function copySundayToAll() {
    hours.value = hours.value.map(() => hours.value[0]);
}

async function save() {
    message.value = '';
    errorMessage.value = '';

    if (!allValid.value) {
        errorMessage.value = 'Each day needs a number between 0 and 24.';
        return;
    }

    saving.value = true;

    try {
        const response = await fetch(props.updateUrl, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': props.csrfToken,
            },
            body: JSON.stringify({ hours: hours.value.map((value) => Number(value)) }),
        });

        if (response.status === 422) {
            const body = await response.json();
            const first = Object.values(body.errors ?? {})[0];
            errorMessage.value = first?.[0] ?? 'Invalid value.';
            return;
        }
        if (!response.ok) throw new Error('Request failed');

        const data = await response.json();
        hours.value = data.hours.map((value) => Number(value));
        message.value = 'Saved.';
    } catch (error) {
        errorMessage.value = 'Could not save. Please try again.';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div class="page">
        <h1>Settings</h1>

        <form class="card" @submit.prevent="save">
            <p class="lead">How many hours can you work each day?</p>
            <p class="hint">
                Your daily plan and your calendar use the hours of each day. Put 0 for a rest day.
            </p>

            <div v-for="(name, index) in dayNames" :key="name" class="row">
                <label :for="`day-${index}`" class="day">{{ name }}</label>

                <input
                    :id="`day-${index}`"
                    v-model="hours[index]"
                    type="number"
                    step="0.5"
                    min="0"
                    max="24"
                    :class="{ invalid: !isValid(hours[index]) }"
                />
                <span class="unit">hours</span>

                <span class="bar"><span class="fill" :style="{ width: barWidth(hours[index]) + '%' }"></span></span>

                <span class="rest" :class="{ on: isValid(hours[index]) && Number(hours[index]) === 0 }">Rest day</span>
            </div>

            <div class="foot">
                <p class="total">Total per week: <strong>{{ formatHours(total) }}</strong></p>

                <div class="buttons">
                    <button type="button" class="ghost" @click="copySundayToAll">Copy Sunday to all</button>
                    <button type="submit" class="primary" :disabled="saving">
                        {{ saving ? 'Saving...' : 'Save' }}
                    </button>
                </div>
            </div>

            <p v-if="message" class="ok">{{ message }}</p>
            <p v-if="errorMessage" class="error">{{ errorMessage }}</p>
        </form>
    </div>
</template>

<style scoped>
.page {
    max-width: 640px;
    margin: 40px auto;
    padding: 0 16px;
}
h1 {
    font-size: 22px;
    margin: 0 0 20px;
}
.card {
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 12px;
    padding: 20px;
}
.lead {
    font-weight: 600;
    margin: 0;
}
.hint {
    color: var(--text-secondary);
    font-size: 14px;
    margin: 4px 0 14px;
}
.row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 0;
    border-bottom: 1px solid var(--border);
}
.row:last-of-type {
    border-bottom: none;
}
.day {
    width: 96px;
    font-size: 14px;
    font-weight: 500;
}
input {
    width: 76px;
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 6px 8px;
    font-size: 15px;
}
input:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(91, 123, 78, 0.25);
}
input.invalid {
    border-color: var(--priority-urgent);
}
.unit {
    color: var(--text-secondary);
    font-size: 13px;
}
.bar {
    flex: 1;
    min-width: 30px;
    height: 7px;
    background: var(--border);
    border-radius: 999px;
    overflow: hidden;
}
.fill {
    display: block;
    height: 100%;
    background: var(--primary);
}
.rest {
    font-size: 11px;
    font-weight: 600;
    background: var(--pink-soft);
    color: var(--pink-dark);
    border-radius: 999px;
    padding: 2px 10px;
    visibility: hidden;
    white-space: nowrap;
}
.rest.on {
    visibility: visible;
}
.foot {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 16px;
}
.total {
    margin: 0;
    color: var(--text-secondary);
}
.total strong {
    color: var(--text);
    font-size: 16px;
}
.buttons {
    display: flex;
    gap: 8px;
}
button {
    border: none;
    border-radius: 8px;
    padding: 9px 16px;
    font-weight: 600;
    cursor: pointer;
}
.primary {
    background: var(--primary);
    color: #fff;
}
.primary:hover {
    background: var(--primary-hover);
}
.primary:disabled {
    opacity: 0.6;
    cursor: default;
}
.ghost {
    background: transparent;
    border: 1px solid var(--border);
    color: var(--text-secondary);
}
.ghost:hover {
    background: var(--bg);
}
.ok {
    color: var(--priority-low);
    font-size: 14px;
    margin: 12px 0 0;
}
.error {
    color: var(--priority-urgent);
    font-size: 14px;
    margin: 12px 0 0;
}
@media (max-width: 520px) {
    .day {
        width: 78px;
    }
    .bar {
        display: none;
    }
}
</style>