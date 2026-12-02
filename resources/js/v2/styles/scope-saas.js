const scope = '.crm-vue-content';

export default function scopeSaas() {
    return {
        postcssPlugin: 'crm-scope-saas',
        Once(root) {
            if (!root.source?.input.file?.replaceAll('\\', '/').endsWith('/resources/js/v2/styles/legacy.scss')) return;

            const animations = new Map();
            root.walkAtRules(/keyframes$/, (rule) => {
                const name = rule.params.trim();
                animations.set(name, `crm-vue-${name}`);
                rule.params = animations.get(name);
            });
            root.walkDecls(/^(?:-webkit-)?animation(?:-name)?$/, (declaration) => {
                for (const [name, scopedName] of animations) {
                    const escapedName = name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                    declaration.value = declaration.value.replace(new RegExp(`(?<![\\w-])${escapedName}(?![\\w-])`, 'g'), scopedName);
                }
            });
            root.walkRules((rule) => {
                if (rule.parent?.type === 'atrule' && /keyframes$/.test(rule.parent.name)) return;
                rule.selectors = rule.selectors.map((selector) => {
                    if (/^(?:html|body|:root)(?=[\s:.#\[]|$)/.test(selector)) {
                        return scope + selector.replace(/^(?:html|body|:root)/, '').replace(/^\s+(?:html|body)(?=[\s:.#\[]|$)/, '');
                    }
                    return `${scope} ${selector}`;
                });
            });
        },
    };
}
