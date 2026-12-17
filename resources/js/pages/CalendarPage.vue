<script setup>
import { computed, ref } from 'vue';
import TaskCard from '../components/TaskCard.vue';

const props = defineProps({
    week: { type: Object, required: true },
    baseUrl: String,
});

const loadText = {
    free: 'Free day',
    light: 'Light day',
    busy: 'Busy day',
    almost: 'Almost full',
    over: 'Too full',
    rest: 'Rest day',
};

function formatMinutes(total) {
    const minutes = Math.max(0, Math.round(total));
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    if (h === 0) return `${m}m`;
    if (m === 0) return `${h}h`;
    return `${h}h ${m}m`;
}

function parseDate(value) {
    const [y, m, d] = value.split('-').map(Number);
    return new Date(y, m - 1, d);
}

function initialIndex() {
    const todayIndex = props.week.days.findIndex((d) => d.is_today);
    if (todayIndex !== -1) return todayIndex;

    const firstWithTasks = props.week.days.findIndex((d) => d.tasks.length > 0);
    return firstWithTasks !== -1 ? firstWithTasks : 0;
}

const selected = ref(initialIndex());
const day = computed(() => props.week.days[selected.value]);

const rangeText = computed(() => {
    const options = { day: 'numeric', month: 'short' };
    const start = parseDate(props.week.week_start).toLocaleDateString(undefined, options);
    const end = parseDate(props.week.week_end).toLocaleDateString(undefined, options);
    return `${start} - ${end}`;
});

const busiestName = computed(() =>
    props.week.summary.busiest ? props.week.summary.busiest.split(' ')[0] : 'None'
);

const previousUrl = computed(() => `${props.baseUrl}?week=${props.week.previous_week}`);
const nextUrl = computed(() => `${props.baseUrl}?week=${props.week.next_week}`);

function percent(item) {
    if (item.available_minutes <= 0) return item.minutes > 0 ? 100 : 0;
    return Math.min(100, Math.round((item.minutes / item.available_minutes) * 100));
}
</script>

<template>
    <div class="page">
        <header>
            <h1>Calendar</h1>
            <nav class="nav">
                <a :href="previousUrl" aria-label="Previous week">&larr;</a>
                <span class="range">{{ rangeText }}</span>
                <a :href="nextUrl" aria-label="Next week">&rarr;</a>
                <a v-if="!week.is_current_week" :href="baseUrl" class="today-link">Today</a>
            </nav>
        </header>

        <section class="hero">
            <small>YOUR WEEK AT A GLANCE</small>
            <div class="stats">
                <div><strong>{{ week.summary.tasks }}</strong> tasks</div>
                <div><strong>{{ formatMinutes(week.summary.planned_minutes) }}</strong> planned</div>
                <div><strong>{{ busiestName }}</strong> busiest day</div>
            </div>
        </section>

        <section v-if="week.is_current_week && week.overdue.length > 0" class="box overdue">
            <h2>OVERDUE</h2>
            <TaskCard v-for="task in week.overdue" :key="task.id" :task="task" />
        </section>

        <div class="legend">
            <span class="light">Light</span>
            <span class="busy">Busy</span>
            <span class="almost">Almost full</span>
            <span class="over">Too full</span>
            <span class="rest">Rest day</span>
        </div>

        <div class="strip">
            <button
                v-for="(item, index) in week.days"
                :key="item.date"
                type="button"
                class="pill"
                :class="[item.load, { selected: index === selected, past: item.is_past }]"
                @click="selected = index"
            >
                <span class="today-tag">{{ item.is_today ? 'TODAY' : '' }}</span>
                <span class="dname">{{ item.name }}</span>
                <strong>{{ item.number }}</strong>
                <span class="track"><span class="fill" :style="{ width: percent(item) + '%' }"></span></span>
                <span class="alert">{{ item.load === 'over' ? '!' : '' }}</span>
            </button>
        </div>

        <div class="banner" :class="day.load">
            <div>
                <strong>{{ day.full }}<template v-if="day.is_today"> · Today</template></strong>
                               <div>{{ day.open_count }} task{{ day.open_count === 1 ? '' : 's' }} · {{ formatMinutes(day.minutes) }} of {{ formatMinutes(day.available_minutes) }}</div>
            </div>
            <strong class="state">{{ loadText[day.load] }}</strong>
        </div>

        <p v-if="day.tasks.length === 0" class="none">Nothing planned. A free day.</p>
        <TaskCard v-for="task in day.tasks" :key="task.id" :task="task" />

        <section v-if="week.is_current_week && week.no_deadline.length > 0" class="box nodeadline">
            <h2>NO DEADLINE</h2>
            <TaskCard v-for="task in week.no_deadline" :key="task.id" :task="task" />
        </section>
    </div>
</template>

<style scoped>
.page {
    max-width: 760px;
    margin: 40px auto;
    padding: 0 16px;
}
header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 14px;
}
h1 {
    font-size: 22px;
    margin: 0;
}
.nav {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    color: var(--text-secondary);
}
.nav a {
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 5px 11px;
    color: var(--text);
    text-decoration: none;
}
.nav a:hover {
    background: var(--bg);
}
.nav .today-link {
    color: var(--primary);
    font-weight: 600;
}
.range {
    min-width: 92px;
    text-align: center;
}
.hero {
    background: linear-gradient(135deg, var(--pink), #d98aa5);
    color: #fff;
    border-radius: 16px;
    padding: 16px 18px;
    margin-bottom: 14px;
}
.hero small {
    font-size: 11px;
    letter-spacing: 0.05em;
    opacity: 0.9;
}
.stats {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 28px;
    margin-top: 6px;
    font-size: 13px;
}
.stats strong {
    display: block;
    font-size: 20px;
}
.box {
    border-radius: 12px;
    padding: 12px 14px 4px;
    margin-bottom: 14px;
}
.box h2 {
    font-size: 12px;
    letter-spacing: 0.04em;
    margin: 0 0 10px;
}
.overdue {
    background: #f8e6e4;
    border: 1px solid var(--priority-urgent);
}
.overdue h2 {
    color: var(--priority-urgent-text);
}
.nodeadline {
    background: rgba(255, 255, 255, 0.55);
    border: 1.5px dashed #cfc6b4;
    margin-top: 18px;
}
.nodeadline h2 {
    color: var(--text-secondary);
}
.legend {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    font-size: 12px;
    color: var(--text-secondary);
    margin-bottom: 8px;
}
.legend span::before {
    content: '';
    display: inline-block;
    width: 11px;
    height: 11px;
    border-radius: 3px;
    margin-right: 5px;
    vertical-align: -1px;
    background: var(--bar-tone);
}
.free { --bg-tone: #fbf8f2; --bar-tone: #d6cdb9; }
.light { --bg-tone: #d6e8cc; --bar-tone: #6c9a5b; }
.busy { --bg-tone: #f6e8b0; --bar-tone: #d4af2c; }
.almost { --bg-tone: #f9d9b3; --bar-tone: #d98a3d; }
.over { --bg-tone: #f3c6c2; --bar-tone: #c0504d; }
.rest { --bg-tone: #f1d3dc; --bar-tone: #d98aa5; }
.strip {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 6px;
    margin-bottom: 12px;
}
.pill {
    display: flex;
    flex-direction: column;
    align-items: center;
    background: var(--bg-tone);
    border: 2px solid transparent;
    border-radius: 14px;
    box-shadow: inset 0 0 0 1px var(--bar-tone);
    padding: 6px 4px 6px;
    cursor: pointer;
    color: var(--text-secondary);
    font: inherit;
    font-size: 12px;
}
.pill.past {
    opacity: 0.55;
}
.pill.selected {
    border-color: var(--pink);
}
.pill strong {
    font-size: 18px;
    color: var(--text);
    margin: 2px 0 6px;
}
.today-tag {
    font-size: 9px;
    font-weight: 700;
    color: var(--pink);
    height: 12px;
}
.track {
    display: block;
    width: calc(100% - 14px);
    height: 5px;
    background: rgba(255, 255, 255, 0.75);
    border-radius: 3px;
    overflow: hidden;
}
.fill {
    display: block;
    height: 100%;
    background: var(--bar-tone);
}
.alert {
    font-size: 11px;
    font-weight: 700;
    color: #c0504d;
    height: 14px;
}
.banner {
    background: var(--bg-tone);
    border: 1px solid var(--bar-tone);
    border-radius: 12px;
    padding: 10px 14px;
    margin-bottom: 10px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    font-size: 13px;
}
.banner strong {
    font-size: 14px;
}
.none {
    color: var(--text-secondary);
    margin: 4px 2px 12px;
}
@media (max-width: 520px) {
    .pill {
        padding: 5px 2px;
        font-size: 10px;
    }
    .pill strong {
        font-size: 15px;
    }
    .legend {
        display: none;
    }
}
</style>