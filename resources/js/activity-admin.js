// Structured admin editor. Only administrators receive answer-key configuration.
for (const builder of document.querySelectorAll('.activity-question-builder')) {
    const json = builder.querySelector('textarea');
    const list = builder.querySelector('[data-question-list]');
    const stage = Number(builder.dataset.stage);
    let questions;
    try { questions = JSON.parse(json.value || '[]'); } catch { questions = []; }
    const field = (label, value, multiline=false) => {
        const wrapper=document.createElement('label');wrapper.textContent=label;
        const input=document.createElement(multiline?'textarea':'input');input.className='form-input';input.value=value;input.required=true;if(multiline)input.rows=3;else input.maxLength=2000;wrapper.append(input);return {wrapper,input};
    };
    function sync(){
        questions=[...list.children].map(card=>({prompt:card.querySelector('[data-prompt]').value,pattern:card.querySelector('[data-pattern]')?.value||'',answers:card.querySelector('[data-answers]').value.split('\n').filter(x=>x.trim()).map(line=>line.split('|').map(x=>x.trim()).filter(Boolean)),ordered:card.querySelector('[data-ordered]')?.checked||false}));
        json.value=JSON.stringify(questions,null,2);
    }
    function add(q={prompt:'',pattern:'',answers:[],ordered:false}){
        const card=document.createElement('fieldset');card.className='activity-question';const legend=document.createElement('legend');legend.textContent='Question';card.append(legend);
        const prompt=field(stage===1?'Question':'Clue',q.prompt);prompt.input.dataset.prompt='';card.append(prompt.wrapper);
        if(stage===2){const pattern=field('Partially hidden word / term',q.pattern||'');pattern.input.dataset.pattern='';card.append(pattern.wrapper);}
        const answer=field(stage===1?'Accepted items — one item per line; separate equivalent variants with |':'Accepted answer and variants — one line, separated with |',(q.answers||[]).map(x=>x.join(' | ')).join('\n'),true);answer.input.dataset.answers='';card.append(answer.wrapper);
        if(stage===1){const label=document.createElement('label'),check=document.createElement('input');check.type='checkbox';check.dataset.ordered='';check.checked=!!q.ordered;label.append(check,document.createTextNode(' Answer order matters'));card.append(label);}
        const remove=document.createElement('button');remove.type='button';remove.className='btn btn-secondary';remove.textContent='Remove question';remove.addEventListener('click',()=>{card.remove();sync();});card.append(remove);card.addEventListener('input',sync);list.append(card);sync();
    }
    questions.forEach(add);if(!questions.length)add();
    builder.querySelector('[data-add-question]').addEventListener('click',()=>{if(list.children.length<30)add();});
    json.addEventListener('change',()=>{try{const next=JSON.parse(json.value);if(!Array.isArray(next))return;list.replaceChildren();next.forEach(add);}catch{/* Keep JSON validation errors visible on submit. */}});
    json.required=false;builder.closest('form').addEventListener('submit',sync);
}
