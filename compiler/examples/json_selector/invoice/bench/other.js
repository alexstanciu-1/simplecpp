const fs = require('fs');
const [file, shape, repeats] = process.argv.slice(2);
const invoices = JSON.parse(fs.readFileSync(file, 'utf8'));
for (const v of invoices) for (const item of v.Items) item.Owner = new WeakRef(v);
function project(v) {
    if (shape === '0') return {Id:v.Id};
    const obj = {Id:v.Id, Number:v.Number, CustomerName:v.CustomerName, Currency:v.Currency,
        BillingEmail:v.BillingEmail, PaymentTerms:v.PaymentTerms, Paid:v.Paid};
    if (shape === '2') obj.RecipientIds = v.RecipientIds;
    obj.DeliveryNote = shape === '1' && v.DeliveryNote !== null ? {} : v.DeliveryNote;
    if (shape === '2') obj.Items = v.Items.map(({Description,Quantity,UnitPrice,SKU,Warehouse}) =>
        ({Description,Quantity,UnitPrice,SKU,Warehouse}));
    return obj;
}
function batch(print) {
    let bytes = 0;
    for (const invoice of invoices) {
        const json = JSON.stringify(project(invoice));
        if (print) console.log(json);
        bytes += json.length;
    }
    return bytes;
}
if (+repeats === 0) batch(true);
else {
    for (let i=0;i<3;++i) batch(false);
    let bytes=0;
    const start=process.hrtime.bigint();
    for(let i=0;i<+repeats;++i) bytes+=batch(false);
    console.log(Number(process.hrtime.bigint()-start)/1e9,bytes);
}
