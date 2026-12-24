<style>
    .login-split { min-height: 100vh; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); background: var(--surface); font-size: 15px; }
    .login-side { display: flex; flex-direction: column; align-items: flex-start; justify-content: center; gap: 24px; padding: 48px; background: var(--brand-bg); color: var(--on-brand); }
    .login-side svg { width: 132px; height: 132px; flex: none; }
    .login-side p { margin: 0; }
    .login-name { font-size: 40px; line-height: 1.2; font-weight: 800; }
    .login-side .login-desc { margin-top: 8px; font-size: 18px; line-height: 1.55; color: var(--on-brand-muted); }
    .login-main { display: flex; align-items: center; justify-content: center; padding: 48px; }
    .login-card { width: 100%; max-width: 400px; }
    .login-head { margin: 0 0 24px; }
    .login-head h1 { margin: 0; font-size: 28px; }
    .login-head p { margin: 6px 0 0; overflow-wrap: anywhere; }
    .login-card label { margin: 18px 0 6px; }
    .login-card .login-head + label, .login-card form > label:first-of-type { margin-top: 0; }
    .login-card input:not([type=hidden]) { min-height: 48px; }
    .login-card input:focus-visible { border-color: var(--accent); }
    .login-card input[aria-invalid=true] { border-width: 2px; }
    .login-card .error { margin-top: 6px; }
    .login-card button[type=submit] { width: 100%; margin-top: 18px; min-height: 48px; }
    .login-foot { margin: 8px 0 0; text-align: center; }
    .login-foot a { display: inline-flex; align-items: center; min-height: 44px; padding: 0 10px; font-weight: 600; }
    .login-foot a:hover { color: var(--text-strong); }
    @media (max-width: 899px) {
        .login-split { grid-template-columns: minmax(0, 1fr); grid-template-rows: auto 1fr; }
        .login-side { flex-direction: row; align-items: center; justify-content: flex-start; gap: 10px; width: 100%; max-width: 432px; margin: 0 auto; padding: 40px 16px 0; background: none; color: var(--text-strong); }
        .login-side svg { width: 40px; height: 40px; }
        .login-name { font-size: 22px; }
        .login-desc { display: none; }
        .login-main { align-items: flex-start; padding: 32px 16px; }
    }
</style>
