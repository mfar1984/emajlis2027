# Enjin wajah kamera tetamu

Fail MediaPipe (Google, Apache-2.0) yang dimuat oleh `resources/js/kamera/enjin.js`.

| Fail | Asal |
| :--- | :--- |
| `mesin.bin` | `vision_wasm_internal.wasm` daripada `@mediapipe/tasks-vision` 1.5.0, dimampatkan dengan gzip |
| `pemuat.js` | `vision_wasm_internal.js` daripada pakej yang sama |
| `wajah.bin` | Model `face_landmarker` (float16, 1) |
| `orang.bin` | Model `selfie_segmenter` (float16) |

`mesin.bin` dan `pemuat.js` mesti sama versi dengan pakej dalam `package.json`. Apabila pakej itu dinaik taraf:

```sh
gzip -9nc node_modules/@mediapipe/tasks-vision/wasm/vision_wasm_internal.wasm > resources/mesin/mesin.bin
cp node_modules/@mediapipe/tasks-vision/wasm/vision_wasm_internal.js resources/mesin/pemuat.js
```
