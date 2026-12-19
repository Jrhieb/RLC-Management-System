import assert from 'node:assert/strict';
import test from 'node:test';
import { writeCardLink } from '../../Frontend/js/nfc-registration.js';

// Synthetic reader: tinatawag ang "reading" event na may serialNumber, at nire-record ang write calls.
class FakeReader extends EventTarget {
    constructor(serialNumber) {
        super();
        this.serialNumber = serialNumber;
        this.writes = [];
    }

    scan({ signal } = {}) {
        return new Promise((resolve, reject) => {
            signal?.addEventListener('abort', () => reject(Object.assign(new Error('aborted'), { name: 'AbortError' })));
            setTimeout(() => {
                const event = new Event('reading');
                event.serialNumber = this.serialNumber;
                this.dispatchEvent(event);
            }, 0);
            resolve();
        });
    }

    async write(message) {
        this.writes.push(message);
    }
}

const cardUrl = 'https://rlcp.example/nfc/card/04A1B2C3';
const always = () => true;
const never = () => false;

test('a matching card gets the profile link written after confirmation', async () => {
    const reader = new FakeReader('04:A1:B2:C3');
    const result = await writeCardLink({ supported: true, expectedUid: '04A1B2C3', cardUrl, createReader: () => reader, confirm: always });

    assert.equal(result.status, 'written');
    assert.deepEqual(reader.writes, [{ records: [{ recordType: 'url', data: cardUrl }] }]);
});

test('a different card is refused and nothing is written', async () => {
    const reader = new FakeReader('0027947780');
    const result = await writeCardLink({ supported: true, expectedUid: '04A1B2C3', cardUrl, createReader: () => reader, confirm: always });

    assert.equal(result.status, 'mismatch');
    assert.deepEqual(reader.writes, []);
});

test('declining the overwrite prompt leaves the card unchanged', async () => {
    const reader = new FakeReader('04A1B2C3');
    const result = await writeCardLink({ supported: true, expectedUid: '04A1B2C3', cardUrl, createReader: () => reader, confirm: never });

    assert.equal(result.status, 'cancelled');
    assert.deepEqual(reader.writes, []);
});

test('browsers without Web NFC never create a reader', async () => {
    let created = false;
    const result = await writeCardLink({
        expectedUid: '04A1B2C3',
        cardUrl,
        supported: false,
        createReader: () => {
            created = true;
            return new FakeReader('04A1B2C3');
        },
    });

    assert.equal(result.status, 'unsupported');
    assert.equal(created, false);
});

test('stopping the scan rejects with AbortError so the page can ignore it', async () => {
    const controller = new AbortController();
    const pending = writeCardLink({
        supported: true,
        expectedUid: '04A1B2C3',
        cardUrl,
        signal: controller.signal,
        createReader: () => new FakeReader('04A1B2C3'),
        confirm: always,
    });
    controller.abort();

    await assert.rejects(pending, { name: 'AbortError' });
});

test('cancelling after scanning has started still stops the write', async () => {
    const controller = new AbortController();
    const reader = new FakeReader('04A1B2C3');
    reader.scan = async () => {};
    const pending = writeCardLink({
        supported: true,
        expectedUid: '04A1B2C3',
        cardUrl,
        signal: controller.signal,
        createReader: () => reader,
        confirm: always,
    });
    await new Promise((resolve) => setTimeout(resolve, 0));
    controller.abort();

    await assert.rejects(pending, { name: 'AbortError' });
    assert.deepEqual(reader.writes, []);
});
