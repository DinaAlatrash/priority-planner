<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
    initialSubtasks: { type: Array, default: () => [] },
    storeUrl: String,
    suggestUrl: String,
    bulkUrl: String,
    csrfToken: String,
});

const subtasks = ref([...props.initialSubtasks]);
const newTitle = ref('');
const errorMessage = ref('');

const suggestions = ref([]);
const loadingSuggest = ref(false);
const savingSuggestions = ref(false);
const suggestMessage = ref('');
const suggestError = ref('');

const doneCount = computed(() => subtasks.value.filter((s) => s.is_done).length);
const percent = computed(() =>
    subtasks.value.length === 0
        ? 0
        : Math.round((doneCount.value / subtasks.value.length) * 100)
);
const selectedCount = computed(
    () => suggestions.value.filter((item) => item.selected && item.title.trim() !== '').length
);

const headers = {
    'Content-Type': 'application/json',
    Accept: 'application/json',
    'X-CSRF-TOKEN': props.csrfToken,
};

async function addSubtask() {
    errorMessage.value = '';

    const title = newTitle.value.trim();
    if (title === '') {
        errorMessage.value = 'Write a step first.';
        return;
    }

    try {
        const response = await fetch(props.storeUrl, {
            method: 'POST',
            headers,
            body: JSON.stringify({ title }),
        });

        if (response.status === 422) {
            const body = await response.json();
            errorMessage.value = body.errors?.title?.[0] ?? 'Invalid step.';
            return;
        }
        if (!response.ok) throw new Error('Request failed');

        subtasks.value.push(await response.json());
        newTitle.value = '';
    } catch (error) {
        errorMessage.value = 'Could not add the step. Please try again.';
    }
}

async function toggle(subtask) {
    errorMessage.value = '';

    const previous = subtask.is_done;
    subtask.is_done = !previous;

    try {
        const response = await fetch(`/subtasks/${subtask.id}`, {
            method: 'PATCH',
            headers,
            body: JSON.stringify({ is_done: subtask.is_done }),
        });
        if (!response.ok) throw new Error('Request failed');
    } catch (error) {
        subtask.is_done = previous;
        errorMessage.value = 'Could not update the step. Please try again.';
    }
}

async function remove(subtask) {
    errorMessage.value = '';

    try {
        const response = await fetch(`/subtasks/${subtask.id}`, {
            method: 'DELETE',
            headers,
        });
        if (!response.ok) throw new Error('Request failed');

        subtasks.value = subtasks.value.filter((s) => s.id !== subtask.id);
    } catch (error) {
        errorMessage.value = 'Could not delete the step. Please try again.';
    }
}

async function suggest() {
    suggestMessage.value = '';
    suggestError.value = '';
    loadingSuggest.value = true;

    try {
        const response = await fetch(props.suggestUrl, {
            method: 'POST',
            headers,
            body: JSON.stringify({}),
        });

        if (response.status === 429) {
            suggestError.value = 'You asked for suggestions too many times. Please wait a bit and try again.';
            return;
        }
        if (!response.ok) {
            const body = await response.json().catch(() => ({}));
            suggestError.value = body.message ?? 'Could not get suggestions. Please try again.';
            return;
        }

        const data = await response.json();
        const list = data.suggestions ?? [];

        if (list.length === 0) {
            suggestError.value = 'No suggestions came back. Please try again.';
            return;
        }

        suggestions.value = list.map((item, index) => ({
            id: index,
            title: item.title,
            minutes: item.estimated_minutes,
            selected: true,
        }));
    } catch (error) {
        suggestError.value = 'Could not reach the server. Please try again.';
    } finally {
        loadingSuggest.value = false;
    }
}

function removeSuggestion(id) {
    suggestions.value = suggestions.value.filter((item) => item.id !== id);
}

function discardSuggestions() {
    suggestions.value = [];
    suggestError.value = '';
}

function minutesValue(value) {
    if (value === '' || value === null || value === undefined) return null;
    return Number(value);
}

async function addSelected() {
    suggestMessage.value = '';
    suggestError.value = '';

    const chosen = suggestions.value.filter((item) => item.selected && item.title.trim() !== '');

    if (chosen.length === 0) {
        suggestError.value = 'Choose at least one step.';
        return;
    }

    for (const item of chosen) {
        const minutes = minutesValue(item.minutes);
        if (minutes !== null && (!Number.isInteger(minutes) || minutes < 1 || minutes > 480)) {
            suggestError.value = 'Each time must be a whole number between 1 and 480 minutes, or empty.';
            return;
        }
    }

    savingSuggestions.value = true;

    try {
        const response = await fetch(props.bulkUrl, {
            method: 'POST',
            headers,
            body: JSON.stringify({
                subtasks: chosen.map((item) => ({
                    title: item.title.trim(),
                    estimated_minutes: minutesValue(item.minutes),
                })),
            }),
        });

        if (response.status === 422) {
            const body = await response.json();
            const first = Object.values(body.errors ?? {})[0];
            suggestError.value = first?.[0] ?? 'Invalid steps.';
            return;
        }
        if (!response.ok) throw new Error('Request failed');

        const data = await response.json();
        subtasks.value.push(...data.subtasks);
        suggestions.value = [];
        suggestMessage.value = `${data.subtasks.length} step${data.subtasks.length === 1 ? '' : 's'} added.`;
    } catch (error) {
        suggestError.value = 'Could not save the steps. Please try again.';
    } finally {
        savingSuggestions.value = false;
    }
}
</script>

<template>
    <section class="subtasks">
        <div class="head">
            <h2>Steps</h2>
            <button type="button" class="suggest" :disabled="loadingSuggest" @click="suggest">
                {{ loadingSuggest ? 'Thinking...' : suggestions.length ? 'Suggest again' : 'Suggest steps' }}
            </button>
        </div>

        <p v-if="suggestError" class="error">{{ suggestError }}</p>
        <p v-if="suggestMessage" class="ok">{{ suggestMessage }}</p>

        <div v-if="suggestions.length > 0" class="panel">
            <p class="panel-title">Suggested steps</p>
            <p class="hint">
                Edit the text or the time, untick or remove what you don't want, then add the rest.
            </p>

            <div v-for="item in suggestions" :key="item.id" class="suggestion">
                <input v-model="item.selected" type="checkbox" aria-label="Include this step" />
                <input v-model="item.title" type="text" class="title-input" maxlength="255" />
                <input
                    v-model="item.minutes"
                    type="number"
                    min="1"
                    max="480"
                    class="minutes-input"
                    placeholder="min"
                />
                <button type="button" class="remove" aria-label="Remove suggestion" @click="removeSuggestion(item.id)">&times;</button>
            </div>

            <div class="panel-actions">
                <button type="button" class="primary" :disabled="savingSuggestions" @click="addSelected">
                    {{ savingSuggestions ? 'Saving...' : `Add selected (${selectedCount})` }}
                </button>
                <button type="button" class="ghost" @click="discardSuggestions">Discard</button>
            </div>

            <p class="privacy">The task title, description, and time were sent to an AI service to make these suggestions.</p>
        </div>

        <div v-if="subtasks.length > 0" class="progress">
            <div class="track">
                <div class="fill" :style="{ width: percent + '%' }"></div>
            </div>
            <span class="progress-text">{{ doneCount }} of {{ subtasks.length }} done</span>
        </div>
        <p v-else-if="suggestions.length === 0" class="empty">No steps yet. Break this task into small steps.</p>

        <ul>
            <li v-for="subtask in subtasks" :key="subtask.id">
                <label :class="{ done: subtask.is_done }">
                    <input type="checkbox" :checked="subtask.is_done" @change="toggle(subtask)" />
                    <span>{{ subtask.title }}</span>
                    <span v-if="subtask.estimated_minutes" class="mins">{{ subtask.estimated_minutes }} min</span>
                </label>
                <button type="button" class="remove" aria-label="Delete step" @click="remove(subtask)">&times;</button>
            </li>
        </ul>

        <form class="add" @submit.prevent="addSubtask">
            <input v-model="newTitle" type="text" placeholder="Add a step" maxlength="255" />
            <button type="submit">Add</button>
        </form>

        <p v-if="errorMessage" class="error">{{ errorMessage }}</p>
    </section>
</template>

<style scoped>
.subtasks {
    margin-top: 24px;
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 14px 16px;
}
.head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 12px;
}
h2 {
    font-size: 16px;
    margin: 0;
}
.suggest {
    background: var(--pink-soft);
    color: var(--pink-dark);
    border: none;
    border-radius: 8px;
    padding: 6px 12px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
}
.suggest:hover {
    filter: brightness(0.95);
}
.suggest:disabled {
    opacity: 0.6;
    cursor: default;
}
.panel {
    background: var(--bg);
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 12px 12px 10px;
    margin-bottom: 14px;
}
.panel-title {
    font-weight: 600;
    margin: 0;
}
.hint {
    color: var(--text-secondary);
    font-size: 13px;
    margin: 2px 0 10px;
}
.suggestion {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 6px;
}
.title-input {
    flex: 1;
    min-width: 0;
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 7px 9px;
    font-size: 14px;
    background: #fff;
}
.minutes-input {
    width: 64px;
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 7px 8px;
    font-size: 14px;
    background: #fff;
}
.panel-actions {
    display: flex;
    gap: 8px;
    margin-top: 10px;
}
.primary {
    background: var(--primary);
    color: #fff;
    border: none;
    border-radius: 8px;
    padding: 8px 14px;
    font-weight: 600;
    cursor: pointer;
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
    color: var(--text-secondary);
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 8px 14px;
    cursor: pointer;
}
.privacy {
    color: var(--text-secondary);
    font-size: 12px;
    margin: 10px 0 0;
}
.progress {
    margin-bottom: 12px;
}
.track {
    height: 8px;
    background: var(--border);
    border-radius: 999px;
    overflow: hidden;
}
.fill {
    height: 100%;
    background: var(--primary);
    transition: width 0.2s;
}
.progress-text {
    display: block;
    font-size: 13px;
    color: var(--text-secondary);
    margin-top: 4px;
}
.empty {
    color: var(--text-secondary);
    font-size: 14px;
    margin: 0 0 12px;
}
ul {
    list-style: none;
    margin: 0 0 12px;
    padding: 0;
}
li {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 6px 0;
    border-bottom: 1px solid var(--border);
}
label {
    display: flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
}
label.done span {
    text-decoration: line-through;
    color: var(--text-secondary);
}
.mins {
    color: var(--text-secondary);
    font-size: 12px;
}
.remove {
    background: transparent;
    border: none;
    color: var(--text-secondary);
    font-size: 18px;
    cursor: pointer;
}
.remove:hover {
    color: var(--priority-urgent);
}
.add {
    display: flex;
    gap: 8px;
}
.add input {
    flex: 1;
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 8px 10px;
    font-size: 14px;
}
.add button {
    background: var(--primary);
    color: #fff;
    border: none;
    border-radius: 8px;
    padding: 8px 16px;
    cursor: pointer;
}
.add button:hover {
    background: var(--primary-hover);
}
.error {
    color: var(--priority-urgent);
    font-size: 13px;
    margin: 8px 0;
}
.ok {
    color: var(--priority-low);
    font-size: 13px;
    margin: 8px 0;
}
@media (max-width: 520px) {
    .suggestion {
        flex-wrap: wrap;
    }
    .title-input {
        flex-basis: calc(100% - 40px);
    }
}
</style>