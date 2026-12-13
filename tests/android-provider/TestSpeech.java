package dev.surfacephp.fixture;

import android.content.Intent;
import android.os.Bundle;
import android.os.RemoteException;
import android.speech.RecognitionService;
import android.speech.SpeechRecognizer;
import java.util.ArrayList;
import java.util.Collections;

/** Deterministic framework callback source, never records audio. */
public final class TestSpeech extends RecognitionService {
    @Override protected void onStartListening(Intent request, Callback listener) {
        try {
            listener.readyForSpeech(new Bundle());
            listener.beginningOfSpeech();
            listener.partialResults(result("Partial"));
            listener.endOfSpeech();
            listener.results(result("Transcribed"));
        } catch (RemoteException e) {
            throw new IllegalStateException(e);
        }
    }

    private Bundle result(String text) {
        Bundle result = new Bundle();
        result.putStringArrayList(SpeechRecognizer.RESULTS_RECOGNITION,
            new ArrayList<>(Collections.singletonList(text)));
        return result;
    }

    @Override protected void onCancel(Callback listener) {}
    @Override protected void onStopListening(Callback listener) {}
}
