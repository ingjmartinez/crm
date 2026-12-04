<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class ZonaEncargadoUsuarioTest extends TestCase
{
    public function test_row_autosave_handles_success_conflicts_disconnects_and_duplicate_submissions(): void
    {
        $script = <<<'JS'
import assert from 'node:assert/strict';
import {pathToFileURL} from 'node:url';
let ready;
const makeSelect=(empleado,actual)=>({
    dataset:{empleadoId:empleado,empleadoActivo:'1',usuarioActual:actual,url:'/zona-encargados/7/usuario'},
    value:actual,disabled:false,status:{className:'',textContent:''},
    options:[{value:'',dataset:{}},{value:'11',dataset:{empleadoVinculado:'42',usuarioLabel:'Ana · ana@test'}},{value:'12',dataset:{empleadoVinculado:'',usuarioLabel:'Bea · bea@test'}}],
    closest(){return {querySelector:()=>this.status};},addEventListener(name,handler){this.handler=handler;}
});
const first=makeSelect('42','11'),second=makeSelect('43','');
globalThis.document={addEventListener(name,callback){ready=callback;},querySelector(){return {content:'token'};},querySelectorAll(){return [first,second];}};
const pending=[];
globalThis.fetch=(url,options)=>new Promise((resolve,reject)=>pending.push({url,options,resolve,reject}));
const {guardarUsuarioEncargado}=await import(pathToFileURL(process.argv[1]));
ready();assert.equal(typeof first.handler,'function');
first.value='12';
const saving=guardarUsuarioEncargado(first);
assert.equal(first.disabled,true);assert.equal(first.status.textContent,'Guardando…');
await guardarUsuarioEncargado(first);assert.equal(pending.length,1);
assert.equal(pending[0].options.headers['X-CSRF-TOKEN'],'token');
assert.deepEqual(JSON.parse(pending[0].options.body),{user_id:12,empleado_id:42,usuario_anterior_id:11});
pending[0].resolve({ok:true,json:async()=>({user_id:12,mensaje:'Guardado'})});await saving;
assert.equal(first.dataset.usuarioActual,'12');assert.equal(first.disabled,false);assert.equal(first.status.textContent,'Guardado');
assert.equal(second.options[2].disabled,true);assert.equal(second.options[1].disabled,false);
assert.equal(second.options[1].textContent,'Ana · ana@test');
first.value='11';const conflicting=guardarUsuarioEncargado(first);
pending[1].resolve({ok:false,status:422,json:async()=>({errors:{user_id:['Esta cuenta ya pertenece a otro empleado.']}})});await conflicting;
assert.equal(first.value,'12');assert.equal(first.dataset.usuarioActual,'12');
assert.ok(first.status.textContent.includes('otro empleado'));
first.value='11';const disconnected=guardarUsuarioEncargado(first);pending[2].reject(new TypeError('Failed to fetch'));await disconnected;
assert.equal(first.value,'12');assert.equal(first.disabled,false);assert.ok(first.status.textContent.includes('conectar'));
first.value='11';const serverError=guardarUsuarioEncargado(first);
pending[3].resolve({ok:false,status:500,json:async()=>({message:'Server Error'})});await serverError;
assert.equal(first.value,'12');assert.ok(first.status.textContent.includes('HTTP 500'));
first.value='11';const missingConfirmation=guardarUsuarioEncargado(first);
pending[4].resolve({ok:true,json:async()=>({})});await missingConfirmation;
assert.equal(first.value,'12');assert.ok(first.status.textContent.includes('confirmación'));
assert.equal(first.dataset.usuarioActual,'12');
first.dataset.empleadoActivo='0';first.value='';const cleared=guardarUsuarioEncargado(first);
pending[5].resolve({ok:true,json:async()=>({user_id:null,mensaje:'Sin usuario vinculado'})});await cleared;
assert.equal(first.dataset.usuarioActual,'');assert.equal(first.disabled,true);
assert.equal(second.options[2].disabled,false);
JS;
        $process = new Process(['node', '--input-type=module', '-e', $script, dirname(__DIR__, 2).'/public/js/encargado-usuarios.js']);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
    }
}
