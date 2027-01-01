import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import { readFileSync } from 'node:fs';
import { descriptorDistance } from '../../resources/js/biometrics/descriptor-distance.js';
import { drawLandmarkOverlay } from '../../resources/js/biometrics/landmark-overlay.js';
import { createModelPreparation } from '../../resources/js/biometrics/model-preparation.js';
import { captureQualitySequence, evaluateFaceQuality, evaluateEnrollmentPose, qualityMessage, FACE_DESCRIPTOR_DETECTOR, ENROLLMENT_FACE_QUALITY_CONFIG } from '../../resources/js/biometrics/face-quality.js';

function detection(closed) {
    const points = Array.from({ length: 68 }, () => ({ x: 320, y: 220 }));
    for (const [index, x, y] of [[0,220,250],[16,420,250],[17,265,165],[26,375,165],[33,320,220],[48,290,275],[54,350,275],[57,320,300],[8,320,350]]) points[index] = { x, y };
    for (const [start, x] of [[36,275],[42,345]]) {
        const h = closed ? .6 : 4;
        [[0,0],[5,-h],[15,-h],[20,0],[15,h],[5,h]].forEach(([dx,dy],i) => { points[start+i] = { x:x+dx, y:190+dy }; });
    }
    points[33].x = (points[36].x + points[45].x) / 2;
    return { detection: { score:.95, box:{ x:200,y:80,width:240,height:300 } }, landmarks:{ positions:points }, descriptor:Array(128).fill(.01) };
}

async function scanner(obstructed = false) {
    let now = 0, closed = false, submitted, finalChecks = 0, detections = 0;
    const timers = [], elements = new Map();
    const context = new Proxy({}, { get: (obj,key) => obj[key] ?? (() => {}) });
    const element = id => {
        if (!elements.has(id)) elements.set(id, { dataset:{}, style:{setProperty(){}}, handlers:{}, classList:{toggle(){}},
            addEventListener(type,fn){this.handlers[type]=fn;}, getContext:()=>context,
            setAttribute(){},removeAttribute(){},showModal(){this.open=true;},close(){this.open=false;},
            play:async()=>{},replaceChildren(){},appendChild(){},closest:()=>element('stage'),
            videoWidth:640,videoHeight:480, toDataURL:()=> 'data:image/jpeg;base64,c3ludGhldGlj',
        });
        return elements.get(id);
    };
    element('trigger').dataset={ enrollmentUrl:'/synthetic',studentName:'Synthetic' };
    element('selfEnrollmentConsent').checked=true;
    const model = { loadFromUri:async()=>{} };
    const fakeFaceApi = { nets:{tinyFaceDetector:model,faceLandmark68TinyNet:model,faceRecognitionNet:model}, TinyFaceDetectorOptions:class{},
        detectAllFaces:()=>({withFaceLandmarks:()=>({withFaceDescriptors:async()=>{detections++;return [detection(closed)];}})}),
    };
    const source=readFileSync(new URL('../../resources/js/facial-enrollment.js',import.meta.url),'utf8')
        .replace(/^import .*;\r?\n/gm,'').replace("import('@vladmandic/face-api')",'Promise.resolve(fakeFaceApi)');
    vm.runInNewContext(source, {
        fakeFaceApi, performance:{now:()=>now},
        document:{ body:{style:{}},getElementById:element,createElement:()=>element('canvas'),querySelectorAll:selector=>selector==='[data-enroll-student]'?[element('trigger')]:[] },
        navigator:{ mediaDevices:{getUserMedia:async()=>({getTracks:()=>[{stop(){}}],getVideoTracks:()=>[{}]}),enumerateDevices:async()=>[]} },
        window:{addEventListener(){},setTimeout:(fn,ms)=>{timers.push({fn,ms});},location:{reload(){}}},
        createModelPreparation, descriptorDistance,drawLandmarkOverlay,evaluateFaceQuality,evaluateEnrollmentPose,qualityMessage,FACE_DESCRIPTOR_DETECTOR,ENROLLMENT_FACE_QUALITY_CONFIG,
        captureQualitySequence:async(detect,frame,config,progress)=>{finalChecks++;return captureQualitySequence(detect,frame,{...config,stabilityDelayMs:0},progress);},
        createObstructionDetector:()=>({load:async()=>{},detect:async()=>obstructed?[{label:'Mask'}]:[]}),obstructionMatchesFace:()=>true,
        obstructionMessage:()=> 'Remove the mask and try again.',
        guardedFetch:async(url,options)=>{submitted=JSON.parse(options.body);return {ok:true};},
        readJsonResponse:async()=>({student_name:'Synthetic'}),
    });
    await element('trigger').handlers.click();
    return { element, tick:async(eyesClosed=false)=>{closed=eyesClosed;now+=250;const job=timers.findIndex(t=>t.ms!==500);assert(job>=0);await timers.splice(job,1)[0].fn();},
        submitted:()=>submitted,finalChecks:()=>finalChecks, detections:()=>detections };
}

test('front-only scanner saves one template after landmark and quality checks without a blink',async()=>{
    const flow=await scanner();
    assert.equal(flow.element('completeEnrollment').disabled,true);
    await flow.element('completeEnrollment').handlers.click();
    assert.equal(flow.submitted(),undefined);
    await flow.tick();
    assert.equal(flow.finalChecks(),1);
    assert.equal(flow.detections(),5);
    assert.equal(flow.element('completeEnrollment').disabled,false);
    await flow.element('completeEnrollment').handlers.click();
    assert.equal(flow.submitted().descriptors.length,1);
    assert.equal(flow.submitted().descriptors[0].length,128);
    assert.equal(flow.submitted().blink_confirmed,undefined);
});

test('obstruction rejection cannot enable Save or submit a template',async()=>{
    const flow=await scanner(true);
    await flow.tick();
    assert.equal(flow.finalChecks(),1);
    assert.equal(flow.detections(),5);
    assert.equal(flow.element('completeEnrollment').disabled,true);
    assert.match(flow.element('enrollmentMessage').textContent,/Remove the mask/);
    await flow.element('completeEnrollment').handlers.click();
    assert.equal(flow.submitted(),undefined);
});
