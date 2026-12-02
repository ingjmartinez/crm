<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class V2LegacyLayoutTest extends TestCase
{
    public function test_saas_styles_and_animations_are_scoped_without_changing_legacy_or_bi_styles(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';
import postcss from 'postcss';
const base = process.argv[1].replaceAll('\\', '/');
const {default: scopeSaas} = await import(pathToFileURL(base + '/resources/js/v2/styles/scope-saas.js'));
const css = ':root{--vz-primary:blue}html,body{color:black}html body{margin:0}#page-topbar,.card:is(.active,.show){color:red}@media(max-width:767px){.btn{color:blue}}@keyframes spin{from{opacity:0}to{opacity:1}}.busy{animation:spin 1s;animation-name:spin}';
const scoped = await postcss([scopeSaas()]).process(css, {from:base+'/resources/js/v2/styles/legacy.scss'});
scoped.root.walkRules(rule => {
    if (rule.parent.type === 'atrule' && rule.parent.name.endsWith('keyframes')) return;
    for (const selector of rule.selectors) assert.ok(selector.startsWith('.crm-vue-content'), selector);
});
assert.ok(scoped.css.includes('.crm-vue-content{--vz-primary:blue}'));
assert.ok(scoped.css.includes('.crm-vue-content #page-topbar'));
assert.ok(scoped.css.includes('.crm-vue-content .card:is(.active,.show)'));
assert.ok(scoped.css.includes('@keyframes crm-vue-spin'));
assert.ok(scoped.css.includes('animation:crm-vue-spin 1s'));
assert.ok(scoped.css.includes('animation-name:crm-vue-spin'));
for (const file of ['resources/css/app.css','resources/js/bi/bi.css']) {
    const result = await postcss([scopeSaas()]).process(css, {from:base+'/'+file});
    assert.equal(result.css, css);
}
const entry=readFileSync(base+'/resources/js/v2/app.js','utf8');
assert.ok(entry.includes("import './styles/legacy.scss'"));
assert.ok(!entry.includes('AppLayout'));
const blade=readFileSync(base+'/resources/views/v2.blade.php','utf8');
assert.ok(blade.includes("@extends('app')"));
assert.ok(blade.includes('@inertia'));
assert.ok(blade.includes('crm-vue-content'));
assert.ok(!blade.includes('<header'));
assert.ok(!blade.includes('<aside'));
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script, dirname(__DIR__, 2)]);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }
}
