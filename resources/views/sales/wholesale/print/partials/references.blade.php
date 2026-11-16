<table class="ref-tbl">
    <tr>
        <td>
            <table class="ref-inner-tbl">
                @foreach($leftRows as $row)
                    @if(!empty($row['label']))
                    <tr>
                        <td class="ref-k">{{ $row['label'] }}</td>
                        <td class="ref-v">: <b>{{ $row['value'] ?? '-' }}</b></td>
                    </tr>
                    @endif
                @endforeach
            </table>
        </td>
        <td>
            <table class="ref-inner-tbl">
                @foreach($rightRows as $row)
                    @if(!empty($row['label']))
                    <tr>
                        <td class="ref-k">{{ $row['label'] }}</td>
                        <td class="ref-v">: <b>{{ $row['value'] ?? '-' }}</b></td>
                    </tr>
                    @endif
                @endforeach
            </table>
        </td>
    </tr>
</table>
