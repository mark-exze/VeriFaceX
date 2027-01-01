import test from 'node:test';
import assert from 'node:assert/strict';
import { cameraPreferences } from '../../resources/js/cameras/camera-preferences.js';
import { preferredVoice } from '../../resources/js/monitoring/speech-voices.js';
import { initializeMonitoringAudio } from '../../resources/js/monitoring/audio-notifications.js';

test('line and camera settings survive a new page instance and remain isolated by room', () => {
    const data = new Map();
    const storage = { getItem:key=>data.get(key), setItem:(key,value)=>data.set(key,value) };
    cameraPreferences(storage, 'room-1').save({ position:.65,orientation:'horizontal',direction:'reverse',ratio:'9/16',rotation:'90',zoom:2,personBox:'center' });
    assert.deepEqual(cameraPreferences(storage, 'room-1').read(), { position:.65,orientation:'horizontal',direction:'reverse',ratio:'9/16',rotation:'90',zoom:2,personBox:'center' });
    assert.deepEqual(cameraPreferences(storage, 'room-2').read(), {});
    cameraPreferences(storage, 'room-1').save({position:.35});
    assert.equal(cameraPreferences(storage, 'room-1').read().orientation,'horizontal');
});

test('invalid saved values and unavailable browser storage cannot break controls', () => {
    const storage = { getItem:()=>'{"position":9,"orientation":"diagonal","zoom":-2,"secret":"x"}',setItem(){} };
    assert.deepEqual(cameraPreferences(storage,'1').read(),{});
    const blocked = cameraPreferences({getItem(){throw Error();},setItem(){throw Error();}},'1');
    assert.deepEqual(blocked.read(),{});
    assert.doesNotThrow(()=>blocked.save({position:.5}));
});

test('female preference is default and explicit voices or male preference are respected', () => {
    const voices=[{name:'Microsoft David',lang:'en-US',voiceURI:'david',default:true},{name:'Microsoft Zira',lang:'en-US',voiceURI:'zira'}];
    assert.equal(preferredVoice(voices).voiceURI,'zira');
    assert.equal(preferredVoice(voices,'male').voiceURI,'david');
    assert.equal(preferredVoice(voices,'david').voiceURI,'david');
    assert.equal(preferredVoice([]),null);
    assert.equal(preferredVoice([voices[0]]).voiceURI,'david');
});

test('speech uses the female default, restores sound, voice and speaker choices on a new page', async () => {
    const previous = { window:globalThis.window, document:globalThis.document, localStorage:globalThis.localStorage };
    const saved = new Map([['verifacex.monitoring.voice','true']]);
    const handlers = {};
    let spoken;
    const voices = [{name:'Microsoft David',lang:'en-US',voiceURI:'david'}, {name:'Microsoft Zira',lang:'en-US',voiceURI:'zira'}];
    const select={options:[],replaceChildren(){this.options=[];},appendChild(option){this.options.push(option);},addEventListener(name,handler){handlers[name]=handler;}};
    const events={};
    const makeButton = () => ({ setAttribute(){}, addEventListener(name, handler){ this[name] = handler; } });
    const button = makeButton();
    const voiceButton = makeButton();
    globalThis.localStorage={getItem:key=>saved.get(key),setItem:(key,value)=>saved.set(key,value)};
    globalThis.document={documentElement:{lang:'en-PH'},createElement:()=>({})};
    globalThis.window={addEventListener(){},removeEventListener(){},SpeechSynthesisUtterance:class{constructor(text){this.text=text;}},
        speechSynthesis:{getVoices:()=>voices,cancel(){},speak:utterance=>{spoken=utterance;},addEventListener:(name,handler)=>{events[name]=handler;},removeEventListener(){}}};
    try {
        const audio=initializeMonitoringAudio({button,voiceButton,voiceSelect:select});
        assert.equal(select.value,'female');
        audio.speak('id_accepted');
        assert.equal(spoken.voice.voiceURI,'zira');
        select.value='david';handlers.change();
        assert.equal(saved.get('verifacex.monitoring.voice-selection'),'david');
        assert.equal(spoken.voice.voiceURI,'david');
        events.voiceschanged();
        assert.equal(select.value,'david');
        await voiceButton.click();
        await button.click();
        audio.destroy();
        const reopened = initializeMonitoringAudio({button,voiceButton,voiceSelect:select});
        assert.equal(reopened.isMuted(),true);
        assert.equal(reopened.isVoiceEnabled(),false);
        assert.equal(select.value,'david');
        reopened.destroy();
    } finally { Object.assign(globalThis,previous); }
});
