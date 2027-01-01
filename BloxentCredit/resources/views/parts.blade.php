@once
<style>
.bxc-places { display: flex; flex-wrap: wrap; gap: .5rem; }
.bxc-places button, .bxc-sums button { border: 1px solid var(--bx-line); background: var(--bx-fill); color: inherit; font: inherit; font-weight: 600; border-radius: var(--bx-small); padding: .5rem .9rem; cursor: pointer; transition: border-color .15s, color .15s, transform .15s; }
.bxc-places button:hover, .bxc-sums button:hover { border-color: var(--color-primary); }
.bxc-places button:active, .bxc-sums button:active { transform: translateY(1px); }
.bxc-places [aria-current], .bxc-sums [aria-pressed=true] { border-color: var(--color-primary); color: var(--bx-go, var(--color-primary)); }
.bxc-sums { display: flex; flex-wrap: wrap; gap: .5rem; }
.bxc-card { width: 100%; max-width: 32rem; margin-inline: auto; }
.bxc-code { font-size: clamp(1.1rem, .8rem + 1.6vw, 1.5rem); font-weight: 700; letter-spacing: .04em; font-variant-numeric: tabular-nums; user-select: all; overflow-wrap: anywhere; }
.bxc-says { white-space: pre-line; overflow-wrap: anywhere; }
</style>
@endonce
